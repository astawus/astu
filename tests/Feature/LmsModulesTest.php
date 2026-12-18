<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\LmsMaterial;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LmsModulesTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function makeCourse(School $school, array $attributes = []): Course
    {
        return Course::factory()->published()->create(array_merge([
            'school_id' => $school->id,
        ], $attributes));
    }

    protected function enroll(Course $course, Student $student): CourseEnrollment
    {
        return CourseEnrollment::factory()->create([
            'course_id' => $course->id,
            'school_id' => $course->school_id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);
    }

    public function test_assignment_lifecycle_from_creation_to_student_submission_and_grading(): void
    {
        $this->seedAccessControl();
        Storage::fake('local');

        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher');
        $coursesStructure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $coursesStructure['year'], $coursesStructure['grade'], $coursesStructure['section']);
        $studentUser = $this->studentUser($school, $student);

        $course = $this->makeCourse($school);
        $this->enroll($course, $student);

        $this->actingAs($teacher)
            ->post(route('lms.assignments.store', $course), [
                'title' => 'Algebra worksheet',
                'description' => 'Solve the questions.',
                'due_at' => now()->addDay()->toDateTimeString(),
                'max_marks' => 25,
                'is_published' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $assignment = Assignment::query()->firstOrFail();
        $this->assertSame(25.0, (float) $assignment->max_marks);
        $this->assertTrue((bool) $assignment->is_published);
        $this->assertTrue(AuditLog::query()->where('action', 'lms.assignment_created')->exists());

        // Enrolled student can view the assignment and submit work.
        $this->actingAs($studentUser)
            ->get(route('lms.assignments.show', $assignment))
            ->assertOk();

        $this->actingAs($studentUser)
            ->post(route('lms.assignments.submit', $assignment), [
                'content' => 'x = 4',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $submission = AssignmentSubmission::query()->firstOrFail();
        $this->assertSame('submitted', $submission->status);
        $this->assertNull($submission->marks_obtained);

        // A user who is not enrolled cannot view it.
        $outsider = $this->userWithRole($school, 'student');
        $this->actingAs($outsider)->get(route('lms.assignments.show', $assignment))->assertForbidden();

        // A student cannot grade their own submission.
        $this->actingAs($studentUser)
            ->post(route('lms.submissions.grade', $submission), ['marks_obtained' => 25])
            ->assertForbidden();

        // Teacher grades it.
        $this->actingAs($teacher)
            ->post(route('lms.submissions.grade', $submission), [
                'marks_obtained' => 22,
                'feedback' => 'Good work',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $submission->refresh();
        $this->assertSame('graded', $submission->status);
        $this->assertSame(22.0, (float) $submission->marks_obtained);

        // Graded submissions cannot be replaced.
        $this->actingAs($studentUser)
            ->post(route('lms.assignments.submit', $assignment), ['content' => 'Changed answer'])
            ->assertStatus(422);
    }

    public function test_student_submission_requires_content_or_file_and_flags_late_work(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);
        $course = $this->makeCourse($school);
        $this->enroll($course, $student);

        $assignment = Assignment::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'due_at' => now()->subDay(),
            'max_marks' => 10,
        ]);

        $this->actingAs($studentUser)
            ->post(route('lms.assignments.submit', $assignment), [])
            ->assertSessionHasErrors('content');

        $this->actingAs($studentUser)
            ->post(route('lms.assignments.submit', $assignment), ['content' => 'Late answer'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('late', AssignmentSubmission::query()->firstOrFail()->status);
    }

    public function test_quiz_auto_grades_supported_question_types_and_enforces_attempt_limit(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $teacher = $this->userWithRole($school, 'teacher');
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);
        $course = $this->makeCourse($school);
        $this->enroll($course, $student);

        $this->actingAs($teacher)
            ->post(route('lms.quizzes.store', $course), [
                'title' => 'Algebra check',
                'description' => 'Short check',
                'pass_mark_percent' => 50,
                'attempts_allowed' => 1,
                'is_published' => 1,
            ])
            ->assertRedirect();

        $quiz = Quiz::query()->firstOrFail();
        $this->assertTrue((bool) $quiz->is_published);

        // Invalid MCQ (fewer than two options) is rejected.
        $this->actingAs($teacher)
            ->post(route('lms.quizzes.questions', $quiz), [
                'question_type' => 'mcq',
                'question_text' => 'Bad question',
                'marks' => 2,
                'options_text' => 'Only one option',
                'correct_index' => 0,
            ])
            ->assertSessionHasErrors('options_text');

        $this->actingAs($teacher)
            ->post(route('lms.quizzes.questions', $quiz), [
                'question_type' => 'mcq',
                'question_text' => 'What is 2 + 2?',
                'marks' => 2,
                'options_text' => "3\n4\n5",
                'correct_index' => 1,
            ])
            ->assertSessionHas('success');

        $this->actingAs($teacher)
            ->post(route('lms.quizzes.questions', $quiz), [
                'question_type' => 'true_false',
                'question_text' => 'A triangle has four sides.',
                'marks' => 1,
                'correct_text' => 'false',
            ])
            ->assertSessionHas('success');

        $this->actingAs($teacher)
            ->post(route('lms.quizzes.questions', $quiz), [
                'question_type' => 'short_answer',
                'question_text' => 'Name the letter after A.',
                'marks' => 1,
                'correct_text' => 'B',
            ])
            ->assertSessionHas('success');

        $quiz->load('questions');
        $this->assertCount(3, $quiz->questions);

        $this->actingAs($studentUser)
            ->get(route('lms.quizzes.show', $quiz))
            ->assertOk();

        $this->actingAs($studentUser)
            ->post(route('lms.quizzes.attempt', $quiz))
            ->assertRedirect();

        $attempt = QuizAttempt::query()->firstOrFail();
        $this->assertSame('in_progress', $attempt->status);

        $answers = [];
        foreach ($quiz->questions as $question) {
            $answers[$question->id] = match ($question->question_type) {
                'mcq' => '1',
                'true_false' => 'false',
                'short_answer' => ' b ',
            };
        }

        $this->actingAs($studentUser)
            ->post(route('lms.attempts.submit', $attempt), ['answers' => $answers])
            ->assertRedirect()
            ->assertSessionHas('success');

        $attempt->refresh();
        $this->assertSame('graded', $attempt->status);
        $this->assertSame(4.0, (float) $attempt->score);
        $this->assertSame(4.0, (float) $attempt->max_score);

        // The only allowed attempt has been used.
        $this->actingAs($studentUser)
            ->post(route('lms.quizzes.attempt', $quiz))
            ->assertSessionHas('error');

        // Another user cannot submit an attempt that belongs to a different student.
        $otherStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $otherUser = $this->studentUser($school, $otherStudent);
        $this->enroll($course, $otherStudent);

        $this->actingAs($otherUser)
            ->post(route('lms.attempts.submit', $attempt), ['answers' => []])
            ->assertForbidden();
    }

    public function test_library_upload_download_and_permissions(): void
    {
        $this->seedAccessControl();
        Storage::fake('local');

        $school = School::factory()->create();
        $librarian = $this->userWithRole($school, 'librarian');
        $studentUser = $this->userWithRole($school, 'student');

        $this->actingAs($librarian)
            ->get(route('lms.library.index'))
            ->assertOk();

        $this->actingAs($studentUser)
            ->post(route('lms.library.store'), [
                'title' => 'Forbidden upload',
                'file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
            ])
            ->assertForbidden();

        $this->actingAs($librarian)
            ->post(route('lms.library.store'), [
                'title' => 'Physics notes',
                'description' => 'Chapter 1',
                'category' => 'Notes',
                'file' => UploadedFile::fake()->createWithContent('physics.pdf', "%PDF-1.4\n% physics notes\n"),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $material = LmsMaterial::query()->firstOrFail();
        $this->assertSame('Physics notes', $material->title);
        $this->assertSame('active', $material->status);
        Storage::disk('local')->assertExists($material->file_path);

        $this->actingAs($studentUser)
            ->get(route('lms.library.download', $material))
            ->assertOk();

        $this->assertSame(1, $material->fresh()->download_count);

        $otherSchool = School::factory()->create();
        $otherLibrarian = $this->userWithRole($otherSchool, 'librarian');
        $this->actingAs($otherLibrarian)
            ->get(route('lms.library.download', $material))
            ->assertNotFound();
    }

    public function test_message_threads_are_participant_scoped_and_mark_messages_read(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $sender = $this->userWithRole($school, 'teacher');
        $recipient = $this->userWithRole($school, 'librarian');
        $outsider = $this->userWithRole($school, 'teacher');
        $otherSchoolUser = $this->userWithRole(School::factory()->create(), 'teacher');

        $this->actingAs($sender)
            ->post(route('messages.store'), [
                'subject' => 'Library request',
                'body' => 'Please reserve a book.',
                'recipients' => [$recipient->id, $otherSchoolUser->id],
            ])
            ->assertRedirect();

        $thread = MessageThread::query()->firstOrFail();
        $this->assertSame($school->id, $thread->school_id);

        // Only the sender and same-school recipient are participants.
        $this->assertDatabaseHas('message_participants', [
            'message_thread_id' => $thread->id,
            'user_id' => $sender->id,
        ]);
        $this->assertDatabaseHas('message_participants', [
            'message_thread_id' => $thread->id,
            'user_id' => $recipient->id,
        ]);
        $this->assertDatabaseMissing('message_participants', [
            'message_thread_id' => $thread->id,
            'user_id' => $otherSchoolUser->id,
        ]);

        $this->assertSame(1, Message::query()->count());

        $this->actingAs($outsider)
            ->get(route('messages.show', $thread))
            ->assertForbidden();

        $this->actingAs($otherSchoolUser)
            ->get(route('messages.show', $thread))
            ->assertNotFound();

        $this->actingAs($recipient)
            ->get(route('messages.show', $thread))
            ->assertOk()
            ->assertSee('Library request');

        $message = Message::query()->firstOrFail();
        $this->assertNotNull($message->fresh()->read_at);

        $this->actingAs($recipient)
            ->post(route('messages.reply', $thread), ['body' => 'Reserved for you.'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, Message::query()->count());

        // Recipient list only contains users from the same school.
        $this->actingAs($sender)
            ->get(route('messages.create'))
            ->assertOk()
            ->assertSee($recipient->name)
            ->assertDontSee($otherSchoolUser->name);
    }
}
