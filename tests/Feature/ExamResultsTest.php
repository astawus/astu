<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\School;
use App\Services\ItemAnalysisService;
use App\Services\ResultService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ExamResultsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_marks_flow_through_submission_approval_and_publication(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);

        $top = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $middle = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $low = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $this->actingAs($admin)->post(route('exams.store'), [
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'title' => 'Grade 9 Mathematics Final',
            'type' => 'final',
            'exam_date' => today()->toDateString(),
            'max_marks' => 100,
            'pass_marks' => 50,
            'weight' => 100,
        ])->assertRedirect();

        $exam = Exam::query()->latest('id')->firstOrFail();
        $this->assertSame('draft', $exam->status);

        $this->actingAs($admin)->post(route('exams.marks.store', $exam), [
            'marks' => [
                $top->id => ['marks' => 80],
                $middle->id => ['marks' => 60],
                $low->id => ['marks' => 90],
            ],
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('exams.submit', $exam))->assertRedirect();
        $this->assertSame('submitted', $exam->fresh()->status);

        $this->actingAs($admin)->post(route('exams.approve', $exam), [
            'remarks' => 'Approved after moderation.',
        ])->assertRedirect();
        $this->assertSame('approved', $exam->fresh()->status);

        $this->actingAs($admin)->post(route('exams.publish', $exam))->assertRedirect();

        $exam->refresh();
        $this->assertSame('published', $exam->status);
        $this->assertNotNull($exam->published_at);

        $this->assertDatabaseHas('result_approvals', [
            'exam_id' => $exam->id,
            'action' => 'published',
        ]);

        $this->actingAs($admin)->get(route('exams.show', $exam))
            ->assertOk()
            ->assertSee('Approved after moderation.')
            ->assertSee($admin->name);

        $results = app(ResultService::class);

        $summary = $results->summary($top);
        $this->assertSame(80.0, (float) $summary['average']);
        $this->assertCount(1, $summary['rows']);
        $this->assertSame('Mathematics', $summary['rows'][0]['subject_name']);
        $this->assertSame(80.0, (float) $summary['rows'][0]['obtained']);

        $this->assertSame(90.0, $results->averageFor($low));
        $this->assertSame(60.0, $results->averageFor($middle));

        $analysis = app(ItemAnalysisService::class)->analyse($exam);
        $this->assertSame(3, $analysis['exam']['count']);
        $this->assertSame(76.67, (float) $analysis['exam']['mean']);
        $this->assertSame(60.0, (float) $analysis['exam']['minimum']);
        $this->assertSame(90.0, (float) $analysis['exam']['maximum']);
        $this->assertCount(0, $analysis['items']);
        $this->assertNotNull($analysis['note']);
    }

    public function test_marks_cannot_be_changed_after_publication(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $exam = Exam::query()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'title' => 'Published Test',
            'type' => 'class_test',
            'exam_date' => today()->toDateString(),
            'max_marks' => 50,
            'pass_marks' => 25,
            'weight' => 50,
            'status' => 'published',
            'published_at' => now(),
            'approved_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('exams.marks.store', $exam), [
            'marks' => [$student->id => ['marks' => 40]],
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('exam_marks', [
            'exam_id' => $exam->id,
            'student_id' => $student->id,
        ]);
    }

    public function test_batch_result_and_attendance_aggregates_match_single_student_calculations(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);

        $top = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $absent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $noRecords = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $firstExam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 100,
        ]);

        $secondExam = Exam::factory()->published()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 50,
        ]);

        $unpublishedExam = Exam::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'max_marks' => 100,
        ]);

        ExamMark::factory()->create([
            'exam_id' => $firstExam->id,
            'school_id' => $school->id,
            'student_id' => $top->id,
            'marks_obtained' => 80,
        ]);
        ExamMark::factory()->create([
            'exam_id' => $secondExam->id,
            'school_id' => $school->id,
            'student_id' => $top->id,
            'marks_obtained' => 30,
        ]);
        ExamMark::factory()->create([
            'exam_id' => $firstExam->id,
            'school_id' => $school->id,
            'student_id' => $absent->id,
            'marks_obtained' => null,
            'is_absent' => true,
        ]);
        ExamMark::factory()->create([
            'exam_id' => $unpublishedExam->id,
            'school_id' => $school->id,
            'student_id' => $noRecords->id,
            'marks_obtained' => 100,
        ]);

        $session = AttendanceSession::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => $structure['year']->start_date->copy()->addMonth()->toDateString(),
        ]);

        AttendanceRecord::factory()->create([
            'attendance_session_id' => $session->id,
            'school_id' => $school->id,
            'student_id' => $top->id,
            'status' => 'present',
        ]);
        AttendanceRecord::factory()->absent()->create([
            'attendance_session_id' => $session->id,
            'school_id' => $school->id,
            'student_id' => $absent->id,
        ]);

        $results = app(ResultService::class);
        $ids = [$top->id, $absent->id, $noRecords->id];
        $averages = $results->averagesForStudents($ids, $structure['year']->id);
        $rates = $results->attendanceRatesForStudents($ids, $structure['year']);

        $this->assertSame(73.33, $averages[$top->id]);
        $this->assertSame($results->summary($top, $structure['year']->id)['average'], $averages[$top->id]);
        $this->assertSame($results->averageFor($top, $structure['year']->id), $averages[$top->id]);
        $this->assertSame(0.0, $averages[$absent->id]);
        $this->assertSame($results->summary($absent, $structure['year']->id)['average'], $averages[$absent->id]);
        $this->assertSame($results->averageFor($absent, $structure['year']->id), $averages[$absent->id]);
        $this->assertArrayNotHasKey($noRecords->id, $averages);
        $this->assertNull($results->averageFor($noRecords, $structure['year']->id));

        $this->assertSame(100.0, $rates[$top->id]);
        $this->assertSame($results->attendanceRate($top, $structure['year']), $rates[$top->id]);
        $this->assertSame(0.0, $rates[$absent->id]);
        $this->assertSame($results->attendanceRate($absent, $structure['year']), $rates[$absent->id]);
        $this->assertArrayNotHasKey($noRecords->id, $rates);
        $this->assertNull($results->attendanceRate($noRecords, $structure['year']));
    }

    public function test_batch_result_aggregates_respect_the_active_tenant_context(): void
    {
        $this->seedAccessControl();

        $schoolA = School::factory()->create();
        $schoolB = School::factory()->create();
        $structureA = $this->academicSetup($schoolA);
        $structureB = $this->academicSetup($schoolB);

        $studentA = $this->enrolledStudent($schoolA, $structureA['year'], $structureA['grade'], $structureA['section']);
        $studentB = $this->enrolledStudent($schoolB, $structureB['year'], $structureB['grade'], $structureB['section']);
        $attendanceDate = $structureA['year']->start_date->copy()->addMonth()->toDateString();

        foreach ([[$schoolA, $structureA, $studentA, 80], [$schoolB, $structureB, $studentB, 20]] as [$school, $structure, $student, $marks]) {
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
                'marks_obtained' => $marks,
            ]);

            $session = AttendanceSession::factory()->create([
                'school_id' => $school->id,
                'academic_year_id' => $structure['year']->id,
                'grade_level_id' => $structure['grade']->id,
                'section_id' => $structure['section']->id,
                'subject_id' => $structure['subject']->id,
                'date' => $attendanceDate,
            ]);

            AttendanceRecord::factory()->create([
                'attendance_session_id' => $session->id,
                'school_id' => $school->id,
                'student_id' => $student->id,
                'status' => $marks === 80 ? 'present' : 'absent',
            ]);
        }

        $tenant = app(TenantContext::class);
        $tenant->set($schoolA->id, true);

        try {
            $results = app(ResultService::class);
            $ids = [$studentA->id, $studentB->id];

            $averages = $results->averagesForStudents($ids);
            $rates = $results->attendanceRatesForStudents($ids, $structureA['year']);

            $this->assertSame([$studentA->id => 80.0], $averages);
            $this->assertSame([$studentA->id => 100.0], $rates);
        } finally {
            $tenant->reset();
        }
    }
}
