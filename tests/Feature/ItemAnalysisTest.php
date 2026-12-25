<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamQuestion;
use App\Models\QuestionOption;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentResponse;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Services\ItemAnalysisService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ItemAnalysisTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    /**
     * @param  array{year: mixed, grade: mixed, section: mixed, subject: mixed, term: mixed}  $structure
     * @param  array<string, mixed>  $overrides
     */
    private function exam(School $school, array $structure, array $overrides = []): Exam
    {
        return Exam::factory()->create(array_merge([
            'school_id' => $school->id,
            'academic_year_id' => $structure['year']->id,
            'academic_term_id' => $structure['term']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'title' => 'Algebra Midterm',
            'type' => 'midterm',
            'max_marks' => 100,
            'pass_marks' => 50,
            'weight' => 100,
        ], $overrides));
    }

    private function question(Exam $exam, int $number, string $type, float $marks, string $text): ExamQuestion
    {
        return ExamQuestion::withoutGlobalScopes()->create([
            'exam_id' => $exam->id,
            'school_id' => $exam->school_id,
            'question_no' => $number,
            'question_type' => $type,
            'question_text' => $text,
            'marks' => $marks,
        ]);
    }

    private function option(ExamQuestion $question, string $label, string $text, bool $correct): QuestionOption
    {
        return QuestionOption::query()->create([
            'exam_question_id' => $question->id,
            'label' => $label,
            'option_text' => $text,
            'is_correct' => $correct,
        ]);
    }

    public function test_responses_and_analysis_produce_descriptive_discrimination_and_distractor_statistics(): void
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $officer = $this->userWithRole($school, 'exam_officer');
        $exam = $this->exam($school, $structure);

        $totals = [100, 90, 80, 70, 60, 50, 40, 30, 20, 10];
        $students = [];

        foreach ($totals as $index => $total) {
            $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
            $students[] = $student;

            ExamMark::factory()->create([
                'exam_id' => $exam->id,
                'school_id' => $school->id,
                'student_id' => $student->id,
                'marks_obtained' => $total,
            ]);
        }

        $q1 = $this->question($exam, 1, 'mcq', 2, 'What is 2 + 2?');
        $q1A = $this->option($q1, 'A', '4', true);
        $q1B = $this->option($q1, 'B', '3', false);
        $q1C = $this->option($q1, 'C', '5', false);

        $q2 = $this->question($exam, 2, 'mcq', 2, 'Which number is prime?');
        $q2A = $this->option($q2, 'A', '7', true);
        $q2B = $this->option($q2, 'B', '9', false);

        $q3 = $this->question($exam, 3, 'short_answer', 2, 'Show your working for 3 + 3.');
        $writtenMarks = [2, 2, 2, 2, 2, 1, 1, 1, 1, 0];

        foreach ($students as $index => $student) {
            $answers = [];

            if ($index < 5) {
                $answers[$q1->id] = ['option_id' => $q1A->id];
            } elseif ($index < 8) {
                $answers[$q1->id] = ['option_id' => $q1B->id];
            } elseif ($index === 8) {
                $answers[$q1->id] = ['option_id' => $q1C->id];
            }

            $answers[$q2->id] = ['option_id' => $index === 9 ? $q2A->id : $q2B->id];
            $answers[$q3->id] = ['text' => 'Working shown', 'marks' => $writtenMarks[$index]];

            $this->actingAs($officer)
                ->post(route('exams.responses.store', $exam), [
                    'student_id' => $student->id,
                    'answers' => $answers,
                ])
                ->assertRedirect(route('exams.responses', ['exam' => $exam, 'student_id' => $student->id]));
        }

        $this->assertSame(29, StudentResponse::query()->where('exam_id', $exam->id)->count());

        $correctResponse = StudentResponse::query()
            ->where('exam_id', $exam->id)
            ->where('exam_question_id', $q1->id)
            ->where('student_id', $students[0]->id)
            ->firstOrFail();
        $this->assertTrue($correctResponse->is_correct);
        $this->assertSame(2.0, (float) $correctResponse->marks_awarded);

        $incorrectResponse = StudentResponse::query()
            ->where('exam_id', $exam->id)
            ->where('exam_question_id', $q2->id)
            ->where('student_id', $students[0]->id)
            ->firstOrFail();
        $this->assertFalse($incorrectResponse->is_correct);
        $this->assertSame(0.0, (float) $incorrectResponse->marks_awarded);

        $writtenResponse = StudentResponse::query()
            ->where('exam_id', $exam->id)
            ->where('exam_question_id', $q3->id)
            ->where('student_id', $students[0]->id)
            ->firstOrFail();
        $this->assertTrue($writtenResponse->is_correct);
        $this->assertSame(2.0, (float) $writtenResponse->marks_awarded);
        $this->assertDatabaseMissing('student_responses', [
            'exam_id' => $exam->id,
            'exam_question_id' => $q1->id,
            'student_id' => $students[9]->id,
        ]);

        $analysis = app(ItemAnalysisService::class)->analyse($exam);

        $this->assertSame(10, $analysis['exam']['count']);
        $this->assertSame(55.0, $analysis['exam']['mean']);
        $this->assertSame(55.0, $analysis['exam']['median']);
        $this->assertSame(28.72, $analysis['exam']['standard_deviation']);
        $this->assertSame(10.0, $analysis['exam']['minimum']);
        $this->assertSame(100.0, $analysis['exam']['maximum']);
        $this->assertNull($analysis['note']);

        $items = collect($analysis['items'])->keyBy(fn (array $item): int => $item['question']->question_no);
        $analysisQ1 = $items[1];
        $analysisQ2 = $items[2];
        $analysisQ3 = $items[3];

        $this->assertSame(9, $analysisQ1['responses']);
        $this->assertSame(1, $analysisQ1['unanswered']);
        $this->assertSame(0.5, $analysisQ1['difficulty']);
        $this->assertSame(1.0, $analysisQ1['discrimination']);
        $this->assertSame(0.87, $analysisQ1['point_biserial']);
        $this->assertSame(1.0, $analysisQ1['mean_score']);
        $this->assertSame([], $analysisQ1['flags']);

        $q1Distractors = collect($analysisQ1['distractors'])->keyBy('label');
        $this->assertSame(5, $q1Distractors['A']['chosen']);
        $this->assertSame(50.0, $q1Distractors['A']['percentage']);
        $this->assertTrue($q1Distractors['A']['is_correct']);
        $this->assertSame(3, $q1Distractors['B']['chosen']);
        $this->assertSame(30.0, $q1Distractors['B']['percentage']);
        $this->assertSame(1, $q1Distractors['C']['chosen']);
        $this->assertSame(10.0, $q1Distractors['C']['percentage']);

        $this->assertSame(10, $analysisQ2['responses']);
        $this->assertSame(0, $analysisQ2['unanswered']);
        $this->assertSame(0.1, $analysisQ2['difficulty']);
        $this->assertSame(-0.333, $analysisQ2['discrimination']);
        $this->assertSame(-0.522, $analysisQ2['point_biserial']);
        $this->assertSame(0.2, $analysisQ2['mean_score']);
        $this->assertSame([
            'Very difficult',
            'Low discrimination — review wording or scoring',
            'Weak correlation with total score',
        ], $analysisQ2['flags']);

        $q2Distractors = collect($analysisQ2['distractors'])->keyBy('label');
        $this->assertSame(1, $q2Distractors['A']['chosen']);
        $this->assertSame(10.0, $q2Distractors['A']['percentage']);
        $this->assertSame(9, $q2Distractors['B']['chosen']);
        $this->assertSame(90.0, $q2Distractors['B']['percentage']);

        $this->assertSame(10, $analysisQ3['responses']);
        $this->assertSame(0.7, $analysisQ3['difficulty']);
        $this->assertSame(0.667, $analysisQ3['discrimination']);
        $this->assertSame(0.892, $analysisQ3['point_biserial']);
        $this->assertSame(1.4, $analysisQ3['mean_score']);
        $this->assertSame([], $analysisQ3['distractors']);
        $this->assertSame([], $analysisQ3['flags']);

        $this->actingAs($officer)
            ->get(route('exams.analysis', $exam))
            ->assertOk()
            ->assertSee('Item analysis')
            ->assertSee('Distractor analysis')
            ->assertSee('Very difficult')
            ->assertSee('50%');

        $this->actingAs($officer)
            ->get(route('exams.responses', ['exam' => $exam, 'student_id' => $students[0]->id]))
            ->assertOk()
            ->assertSee('What is 2 + 2?')
            ->assertSee('Correct · 2 mark(s)')
            ->assertSee('Incorrect · 0 mark(s)')
            ->assertSee('Working shown');
    }

    public function test_analysis_uses_only_marked_students_and_reports_insufficient_data(): void
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $officer = $this->userWithRole($school, 'exam_officer');
        $exam = $this->exam($school, $structure);

        $students = [];

        foreach (range(1, 4) as $index) {
            $students[] = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        }

        foreach ([0, 1, 2] as $index) {
            ExamMark::factory()->create([
                'exam_id' => $exam->id,
                'school_id' => $school->id,
                'student_id' => $students[$index]->id,
                'marks_obtained' => 50,
            ]);
        }

        $question = $this->question($exam, 1, 'mcq', 2, 'Pick the correct option');
        $correct = $this->option($question, 'A', 'Correct', true);
        $wrong = $this->option($question, 'B', 'Incorrect', false);

        foreach ($students as $index => $student) {
            $this->actingAs($officer)
                ->post(route('exams.responses.store', $exam), [
                    'student_id' => $student->id,
                    'answers' => [
                        $question->id => ['option_id' => $index < 2 ? $correct->id : $wrong->id],
                    ],
                ])
                ->assertRedirect();
        }

        $analysis = app(ItemAnalysisService::class)->analyse($exam);

        $this->assertSame(3, $analysis['exam']['count']);
        $this->assertSame(
            'Discrimination and point-biserial statistics need at least 4 marked students; results below are descriptive only.',
            $analysis['note'],
        );

        $item = $analysis['items'][0];
        $this->assertSame(3, $item['responses']);
        $this->assertSame(0, $item['unanswered']);
        $this->assertSame(0.667, $item['difficulty']);
        $this->assertNull($item['discrimination']);
        $this->assertNull($item['point_biserial']);
        $this->assertSame(1.33, $item['mean_score']);

        $distractors = collect($item['distractors'])->keyBy('label');
        $this->assertSame(2, $distractors['A']['chosen']);
        $this->assertSame(66.7, $distractors['A']['percentage']);
        $this->assertSame(1, $distractors['B']['chosen']);
        $this->assertSame(33.3, $distractors['B']['percentage']);
    }

    public function test_absent_students_count_as_zero_and_responses_from_unmarked_students_are_ignored(): void
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $officer = $this->userWithRole($school, 'exam_officer');
        $exam = $this->exam($school, $structure);
        $question = $this->question($exam, 1, 'mcq', 2, 'Choose the correct option');
        $correct = $this->option($question, 'A', 'Correct', true);
        $wrong = $this->option($question, 'B', 'Incorrect', false);

        foreach ([10, 8, 6, 4] as $total) {
            $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

            ExamMark::factory()->create([
                'exam_id' => $exam->id,
                'school_id' => $school->id,
                'student_id' => $student->id,
                'marks_obtained' => $total,
            ]);

            $this->actingAs($officer)
                ->post(route('exams.responses.store', $exam), [
                    'student_id' => $student->id,
                    'answers' => [$question->id => ['option_id' => $correct->id]],
                ])
                ->assertRedirect();
        }

        $absent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        ExamMark::factory()->create([
            'exam_id' => $exam->id,
            'school_id' => $school->id,
            'student_id' => $absent->id,
            'marks_obtained' => 99,
            'is_absent' => true,
        ]);

        $unmarked = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->actingAs($officer)
            ->post(route('exams.responses.store', $exam), [
                'student_id' => $unmarked->id,
                'answers' => [$question->id => ['option_id' => $wrong->id]],
            ])
            ->assertRedirect();

        $analysis = app(ItemAnalysisService::class)->analyse($exam);

        $this->assertSame(5, $analysis['exam']['count']);
        $this->assertSame(5.6, $analysis['exam']['mean']);
        $this->assertSame(0.0, $analysis['exam']['minimum']);

        $item = $analysis['items'][0];
        $this->assertSame(4, $item['responses']);
        $this->assertSame(1, $item['unanswered']);
        $this->assertSame(0.8, $item['difficulty']);

        $distractors = collect($item['distractors'])->keyBy('label');
        $this->assertSame(4, $distractors['A']['chosen']);
        $this->assertSame(80.0, $distractors['A']['percentage']);
        $this->assertSame(0, $distractors['B']['chosen']);
        $this->assertSame(0.0, $distractors['B']['percentage']);
    }

    public function test_response_and_analysis_routes_enforce_permissions_section_authorization_and_tenant_isolation(): void
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $otherSection = Section::factory()->forGrade($structure['grade'])->create([
            'name' => $structure['section']->name === 'B' ? 'C' : 'B',
        ]);
        $exam = $this->exam($school, $structure, ['section_id' => $otherSection->id]);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $otherSection);
        $question = $this->question($exam, 1, 'mcq', 2, 'Choose one');
        $correct = $this->option($question, 'A', 'Yes', true);
        $this->option($question, 'B', 'No', false);

        $this->get(route('exams.responses', $exam))->assertRedirect(route('login'));

        $studentUser = $this->studentUser($school, $student);
        $this->actingAs($studentUser)->get(route('exams.responses', $exam))->assertForbidden();
        $this->actingAs($studentUser)->get(route('exams.analysis', $exam))->assertForbidden();

        $teacherUser = $this->userWithRole($school, 'teacher');
        $teacher = Teacher::factory()->forSchool($school)->create(['user_id' => $teacherUser->id]);

        TeacherAssignment::query()->create([
            'school_id' => $school->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $structure['subject']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'academic_year_id' => $structure['year']->id,
        ]);

        $this->actingAs($teacherUser)->get(route('exams.show', $exam))->assertForbidden();
        $this->actingAs($teacherUser)->get(route('exams.responses', $exam))->assertForbidden();
        $this->actingAs($teacherUser)->get(route('exams.analysis', $exam))->assertForbidden();
        $this->actingAs($teacherUser)->post(route('exams.responses.store', $exam), [
            'student_id' => $student->id,
            'answers' => [$question->id => ['option_id' => $correct->id]],
        ])->assertForbidden();
        $this->actingAs($teacherUser)->post(route('exams.marks.store', $exam), [
            'marks' => [$student->id => ['marks' => 100]],
        ])->assertForbidden();

        $this->assertSame(0, StudentResponse::query()->where('exam_id', $exam->id)->count());
        $this->assertDatabaseMissing('exam_marks', [
            'exam_id' => $exam->id,
            'student_id' => $student->id,
        ]);

        $otherSchool = School::factory()->create();
        $otherOfficer = $this->userWithRole($otherSchool, 'exam_officer');
        $this->actingAs($otherOfficer)->get(route('exams.responses', $exam))->assertNotFound();
        $this->actingAs($otherOfficer)->get(route('exams.analysis', $exam))->assertNotFound();

        TeacherAssignment::query()->create([
            'school_id' => $school->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $structure['subject']->id,
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $otherSection->id,
            'academic_year_id' => $structure['year']->id,
        ]);

        $this->actingAs($teacherUser)->get(route('exams.show', $exam))->assertOk();
        $this->actingAs($teacherUser)->get(route('exams.responses', $exam))->assertOk();
        $this->actingAs($teacherUser)->get(route('exams.analysis', $exam))->assertOk();
        $this->actingAs($teacherUser)->post(route('exams.responses.store', $exam), [
            'student_id' => $student->id,
            'answers' => [$question->id => ['option_id' => $correct->id]],
        ])->assertRedirect();

        $this->assertDatabaseHas('student_responses', [
            'exam_id' => $exam->id,
            'exam_question_id' => $question->id,
            'student_id' => $student->id,
            'selected_option_id' => $correct->id,
            'is_correct' => true,
        ]);
    }

    public function test_response_recording_requires_active_enrollment_and_bounds_written_marks(): void
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $officer = $this->userWithRole($school, 'exam_officer');
        $exam = $this->exam($school, $structure);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $unenrolled = Student::factory()->forSchool($school)->create();
        $question = $this->question($exam, 1, 'short_answer', 2, 'Explain your answer.');

        $this->actingAs($officer)
            ->post(route('exams.responses.store', $exam), [
                'student_id' => $unenrolled->id,
                'answers' => [$question->id => ['text' => 'Answer', 'marks' => 2]],
            ])
            ->assertStatus(422);

        foreach ([3, -1, 'not-a-number'] as $invalidMarks) {
            $this->actingAs($officer)
                ->post(route('exams.responses.store', $exam), [
                    'student_id' => $student->id,
                    'answers' => [$question->id => ['text' => 'Answer', 'marks' => $invalidMarks]],
                ])
                ->assertSessionHasErrors("answers.{$question->id}.marks");
        }

        $this->assertSame(0, StudentResponse::query()->where('exam_id', $exam->id)->count());

        $this->actingAs($officer)
            ->post(route('exams.responses.store', $exam), [
                'student_id' => $student->id,
                'answers' => [$question->id => ['text' => 'Partial answer', 'marks' => 1.5]],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('student_responses', [
            'exam_id' => $exam->id,
            'exam_question_id' => $question->id,
            'student_id' => $student->id,
            'response_text' => 'Partial answer',
            'is_correct' => false,
        ]);

        $response = StudentResponse::query()
            ->where('exam_id', $exam->id)
            ->where('exam_question_id', $question->id)
            ->where('student_id', $student->id)
            ->firstOrFail();
        $this->assertSame(1.5, (float) $response->marks_awarded);
    }
}
