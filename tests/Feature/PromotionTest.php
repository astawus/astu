<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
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

        $nextYear = AcademicYear::factory()->create([
            'school_id' => $school->id,
            'name' => '2027/2028',
            'start_date' => now()->addYear()->month(9)->day(1),
            'end_date' => now()->addYears(2)->month(6)->day(30),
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
}
