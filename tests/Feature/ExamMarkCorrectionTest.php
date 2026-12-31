<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamMarkCorrection;
use App\Models\GradeLevel;
use App\Models\ResultApproval;
use App\Models\School;
use App\Models\Section;
use App\Models\Subject;
use App\Services\ResultService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ExamMarkCorrectionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_authorised_user_can_correct_a_published_mark_with_full_audit_trail(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $exam = $this->publishedExam($school, $structure);
        $mark = ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 70,
        ]);

        $this->actingAs($admin)->post(route('exams.marks.correct', $exam), [
            'student_id' => $student->id,
            'marks' => 85,
            'reason' => 'Transcription error corrected from answer sheet.',
        ])->assertRedirect()->assertSessionHas('success');

        $mark->refresh();
        $this->assertSame(85.0, (float) $mark->marks_obtained);
        $this->assertFalse($mark->is_absent);
        $this->assertSame($admin->id, $mark->updated_by);

        $correction = ExamMarkCorrection::query()->where('exam_id', $exam->id)->firstOrFail();
        $this->assertSame($student->id, $correction->student_id);
        $this->assertSame(70.0, (float) $correction->old_marks_obtained);
        $this->assertFalse($correction->old_is_absent);
        $this->assertSame(85.0, (float) $correction->new_marks_obtained);
        $this->assertFalse($correction->new_is_absent);
        $this->assertSame('Transcription error corrected from answer sheet.', $correction->reason);
        $this->assertSame($admin->id, $correction->corrected_by);

        $this->assertDatabaseHas('result_approvals', [
            'exam_id' => $exam->id,
            'user_id' => $admin->id,
            'action' => 'corrected',
        ]);
        $this->assertStringContainsString($student->fullName(), ResultApproval::query()->where('action', 'corrected')->firstOrFail()->remarks);

        $audit = AuditLog::query()->where('action', 'exam.mark_corrected')->firstOrFail();
        $this->assertSame($exam->id, $audit->model_id);
        $this->assertSame(70.0, (float) $audit->old_values['marks_obtained']);
        $this->assertSame(85.0, (float) $audit->new_values['marks_obtained']);
        $this->assertSame('Transcription error corrected from answer sheet.', $audit->new_values['reason']);

        $this->assertSame(85.0, (float) app(ResultService::class)->averageFor($student, $structure['year']->id));

        $this->actingAs($admin)->get(route('exams.show', $exam))
            ->assertOk()
            ->assertSee('Result corrections')
            ->assertSee('Transcription error corrected from answer sheet.')
            ->assertSee('85');
    }

    public function test_correction_requires_permission_and_expected_roles_hold_it(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $exam = $this->publishedExam($school, $structure);
        $mark = ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 70,
        ]);
        $teacher = $this->userWithRole($school, 'teacher');

        $this->actingAs($teacher)->post(route('exams.marks.correct', $exam), [
            'student_id' => $student->id,
            'marks' => 85,
            'reason' => 'Unauthorised correction attempt.',
        ])->assertForbidden();

        $this->assertSame(70.0, (float) $mark->fresh()->marks_obtained);
        $this->assertDatabaseCount('exam_mark_corrections', 0);

        $this->assertTrue($this->userWithRole($school, 'principal')->hasPermission('exams.correct'));
        $this->assertTrue($this->userWithRole($school, 'academic_director')->hasPermission('exams.correct'));
        $this->assertTrue($this->userWithRole($school, 'exam_officer')->hasPermission('exams.correct'));
        $this->assertFalse($teacher->hasPermission('exams.correct'));
    }

    public function test_correction_validates_reason_range_and_changed_value_and_requires_publication(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $exam = $this->publishedExam($school, $structure);
        $mark = ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 70,
        ]);
        $draft = Exam::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 100,
        ]);
        ExamMark::factory()->create([
            'exam_id' => $draft->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 60,
        ]);

        $this->actingAs($admin)->post(route('exams.marks.correct', $exam), [
            'student_id' => $student->id,
            'marks' => 85,
        ])->assertSessionHasErrors('reason');

        $this->actingAs($admin)->post(route('exams.marks.correct', $exam), [
            'student_id' => $student->id,
            'marks' => 85,
            'reason' => 'nope',
        ])->assertSessionHasErrors('reason');

        $this->actingAs($admin)->post(route('exams.marks.correct', $exam), [
            'student_id' => $student->id,
            'marks' => 150,
            'reason' => 'Score exceeds maximum.',
        ])->assertSessionHasErrors('marks');

        $this->actingAs($admin)->post(route('exams.marks.correct', $exam), [
            'student_id' => $student->id,
            'marks' => 70,
            'reason' => 'Same value should be rejected.',
        ])->assertSessionHasErrors('marks');

        $this->actingAs($admin)->post(route('exams.marks.correct', $draft), [
            'student_id' => $student->id,
            'marks' => 85,
            'reason' => 'Draft results use normal marks entry.',
        ])->assertSessionHas('error');

        $this->assertSame(70.0, (float) $mark->fresh()->marks_obtained);
        $this->assertDatabaseCount('exam_mark_corrections', 0);
    }

    public function test_locked_results_support_absent_and_mark_corrections_and_deny_other_schools(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');
        $structure = $this->academicSetup($school);
        $this->academicSetup($otherSchool);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $exam = $this->publishedExam($school, $structure);
        $exam->update(['status' => 'locked', 'locked_at' => now()]);
        $mark = ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 40,
        ]);

        $this->actingAs($admin)->post(route('exams.marks.correct', $exam), [
            'student_id' => $student->id,
            'absent' => 1,
            'reason' => 'Student was absent and mark was entered in error.',
        ])->assertRedirect()->assertSessionHas('success');

        $mark->refresh();
        $this->assertTrue($mark->is_absent);
        $this->assertNull($mark->marks_obtained);

        $this->actingAs($admin)->post(route('exams.marks.correct', $exam), [
            'student_id' => $student->id,
            'marks' => 55,
            'reason' => 'Absence was reversed after verified medical evidence.',
        ])->assertRedirect()->assertSessionHas('success');

        $mark->refresh();
        $this->assertFalse($mark->is_absent);
        $this->assertSame(55.0, (float) $mark->marks_obtained);
        $this->assertSame(2, ExamMarkCorrection::withoutGlobalScopes()->where('exam_id', $exam->id)->count());

        $this->actingAs($otherAdmin)->post(route('exams.marks.correct', $exam), [
            'student_id' => $student->id,
            'marks' => 90,
            'reason' => 'Cross-school correction must not be possible.',
        ])->assertNotFound();

        $this->assertSame(55.0, (float) $mark->fresh()->marks_obtained);
        $this->assertSame(2, ExamMarkCorrection::withoutGlobalScopes()->where('exam_id', $exam->id)->count());
    }

    /**
     * @param  array{year: AcademicYear, grade: GradeLevel, section: Section, subject: Subject, term: AcademicTerm}  $structure
     */
    protected function publishedExam(School $school, array $structure): Exam
    {
        return Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 100,
        ]);
    }
}
