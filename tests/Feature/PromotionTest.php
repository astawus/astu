<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\PromotionRecord;
use App\Models\School;
use App\Models\StudentEnrollment;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PromotionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_promote_decision_applies_a_new_enrollment_in_the_target_year_and_grade(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);

        $nextStart = now()->addYears(2);

        $nextYear = AcademicYear::factory()->create([
            'school_id' => $school->id,
            'name' => $nextStart->year.'/'.($nextStart->year + 1),
            'start_date' => $nextStart->copy()->month(9)->day(1),
            'end_date' => $nextStart->copy()->addYear()->month(6)->day(30),
            'is_current' => false,
        ]);

        $nextGrade = GradeLevel::factory()->grade(10)->create(['school_id' => $school->id]);

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 100,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 80,
            'is_absent' => false,
        ]);

        $this->actingAs($admin)->post(route('promotion.decide', $student), [
            'academic_year_id' => $structure['year']->id,
            'decision' => 'promote',
            'target_academic_year_id' => $nextYear->id,
            'apply' => '1',
            'remarks' => 'Meets the promotion criteria.',
        ])->assertRedirect()->assertSessionHas('success');

        $record = PromotionRecord::query()->where('student_id', $student->id)->firstOrFail();
        $this->assertSame('promote', $record->decision);
        $this->assertSame($nextGrade->id, $record->to_grade_level_id);
        $this->assertSame(80.0, (float) $record->average);

        $oldEnrollment = StudentEnrollment::withoutGlobalScopes()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $structure['year']->id)
            ->firstOrFail();

        $this->assertSame('completed', $oldEnrollment->status);

        $newEnrollment = StudentEnrollment::withoutGlobalScopes()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $nextYear->id)
            ->firstOrFail();

        $this->assertSame($nextGrade->id, $newEnrollment->grade_level_id);
        $this->assertSame('active', $newEnrollment->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'promotion.decided',
            'school_id' => $school->id,
        ]);
    }

    public function test_applying_a_decision_requires_a_different_target_year(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'section_id' => $structure['section']->id,
            'grade_level_id' => $structure['grade']->id,
            'subject_id' => $structure['subject']->id,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 70,
        ]);

        $this->actingAs($admin)->post(route('promotion.decide', $student), [
            'academic_year_id' => $structure['year']->id,
            'decision' => 'promote',
            'target_academic_year_id' => $structure['year']->id,
            'apply' => '1',
        ])->assertSessionHas('error');

        $this->assertSame(0, PromotionRecord::query()->where('student_id', $student->id)->count());
        $this->assertSame('active', StudentEnrollment::withoutGlobalScopes()
            ->where('student_id', $student->id)
            ->firstOrFail()
            ->status);
    }

    public function test_graduate_decision_marks_the_final_year_student_as_graduated(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school, 12);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'section_id' => $structure['section']->id,
            'grade_level_id' => $structure['grade']->id,
            'subject_id' => $structure['subject']->id,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'marks_obtained' => 75,
        ]);

        $this->actingAs($admin)->post(route('promotion.decide', $student), [
            'academic_year_id' => $structure['year']->id,
            'decision' => 'graduate',
            'apply' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $student->refresh();
        $this->assertSame('graduated', $student->status);

        $enrollment = StudentEnrollment::withoutGlobalScopes()
            ->where('student_id', $student->id)
            ->firstOrFail();

        $this->assertSame('completed', $enrollment->status);
        $this->assertSame('Graduated', $enrollment->transfer_note);

        $record = PromotionRecord::query()->where('student_id', $student->id)->firstOrFail();
        $this->assertSame('graduate', $record->decision);
        $this->assertNull($record->to_grade_level_id);
    }

    public function test_bulk_approval_records_proposed_decisions_and_skips_students_without_results(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);

        $eligible = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $failing = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $withoutMarks = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $exam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 100,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $eligible->id,
            'marks_obtained' => 80,
        ]);
        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $failing->id,
            'marks_obtained' => 40,
        ]);

        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => $structure['year']->start_date->copy()->addMonth()->toDateString(),
        ]);

        foreach ([$eligible, $failing, $withoutMarks] as $student) {
            AttendanceRecord::factory()->create([
                'attendance_session_id' => $session->id,
                'school_id' => $school->id,
                'student_id' => $student->id,
                'status' => 'present',
            ]);
        }

        $this->actingAs($admin)->post(route('promotion.approve-all'), [
            'academic_year_id' => $structure['year']->id,
        ])->assertRedirect()->assertSessionHas('success');

        $eligibleRecord = PromotionRecord::query()->where('student_id', $eligible->id)->firstOrFail();
        $failingRecord = PromotionRecord::query()->where('student_id', $failing->id)->firstOrFail();
        $this->assertSame('promote', $eligibleRecord->decision);
        $this->assertSame(80.0, (float) $eligibleRecord->average);
        $this->assertSame(100.0, (float) $eligibleRecord->attendance_rate);
        $this->assertSame('repeat', $failingRecord->decision);
        $this->assertSame(40.0, (float) $failingRecord->average);
        $this->assertDatabaseMissing('promotion_records', [
            'student_id' => $withoutMarks->id,
            'academic_year_id' => $structure['year']->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'promotion.bulk',
            'school_id' => $school->id,
        ]);
    }
}
