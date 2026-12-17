<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\School;
use App\Services\ItemAnalysisService;
use App\Services\ResultService;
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
}
