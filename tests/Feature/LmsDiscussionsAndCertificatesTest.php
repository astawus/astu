<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseEnrollment;
use App\Models\Discussion;
use App\Models\Lesson;
use App\Models\School;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class LmsDiscussionsAndCertificatesTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array{school: School, course: Course, student: Student, studentUser: User, teacherUser: User, moderator: User}
     */
    protected function makeCourseWithParticipants(): array
    {
        $school = School::factory()->create();
        $structure = $this->academicSetup($school);

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);
        $teacherUser = $this->userWithRole($school, 'teacher');
        $teacher = Teacher::factory()->forSchool($school)->create(['user_id' => $teacherUser->id]);
        $moderator = $this->userWithRole($school, 'external_instructor');

        $course = Course::factory()->published()->create([
            'school_id' => $school->id,
            'instructor_id' => $teacher->id,
            'is_free' => true,
            'price' => 0,
        ]);

        CourseEnrollment::factory()->create([
            'course_id' => $course->id,
            'school_id' => $school->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);

        return compact('school', 'course', 'student', 'studentUser', 'teacherUser', 'moderator');
    }

    public function test_course_discussions_allow_enrolled_participation_and_moderation(): void
    {
        $this->seedAccessControl();

        ['school' => $school, 'course' => $course, 'studentUser' => $studentUser, 'teacherUser' => $teacherUser, 'moderator' => $moderator] = $this->makeCourseWithParticipants();

        $outsider = $this->userWithRole($school, 'student');

        // Enrolled student starts a thread; the announcement flag is ignored for non-moderators.
        $this->actingAs($studentUser)
            ->post(route('lms.discussions.store', $course), [
                'title' => 'UNIQUE-THREAD-ALPHA',
                'body' => 'How do I solve question 4?',
                'is_announcement' => 1,
            ])
            ->assertRedirect(route('lms.discussions.index', $course))
            ->assertSessionHas('success');

        $thread = Discussion::withoutGlobalScopes()->where('title', 'UNIQUE-THREAD-ALPHA')->firstOrFail();
        $this->assertNull($thread->parent_id);
        $this->assertFalse($thread->is_announcement);
        $this->assertSame('visible', $thread->status);
        $this->assertSame($studentUser->id, $thread->user_id);
        $this->assertTrue(AuditLog::query()->where('action', 'lms.discussion_created')->exists());

        // Unenrolled students cannot read or post in the course discussion.
        $this->actingAs($outsider)->get(route('lms.discussions.index', $course))->assertForbidden();
        $this->actingAs($outsider)
            ->post(route('lms.discussions.store', $course), ['title' => 'Sneak', 'body' => 'Not enrolled'])
            ->assertForbidden();

        // The course instructor can open the discussion and post an announcement.
        $this->actingAs($teacherUser)
            ->get(route('lms.discussions.index', $course))
            ->assertOk()
            ->assertSee('UNIQUE-THREAD-ALPHA');

        $this->actingAs($teacherUser)
            ->post(route('lms.discussions.store', $course), [
                'title' => 'Welcome announcement',
                'body' => 'Please read chapter 1 before Friday.',
                'is_announcement' => 1,
            ])
            ->assertRedirect(route('lms.discussions.index', $course));

        $announcement = Discussion::withoutGlobalScopes()->where('title', 'Welcome announcement')->firstOrFail();
        $this->assertTrue($announcement->is_announcement);

        // Student replies to the thread.
        $this->actingAs($studentUser)
            ->post(route('lms.discussions.reply', $thread), ['body' => 'I tried factoring first.'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $reply = Discussion::withoutGlobalScopes()->where('parent_id', $thread->id)->firstOrFail();
        $this->assertSame($studentUser->id, $reply->user_id);
        $this->assertSame($course->id, $reply->course_id);
        $this->assertTrue(AuditLog::query()->where('action', 'lms.discussion_reply')->exists());

        // Replying to a reply keeps the thread flat under the parent thread.
        $this->actingAs($teacherUser)
            ->post(route('lms.discussions.reply', $reply), ['body' => 'Exactly, then check the signs.'])
            ->assertRedirect();
        $secondReply = Discussion::withoutGlobalScopes()->where('id', '!=', $reply->id)->where('body', 'Exactly, then check the signs.')->firstOrFail();
        $this->assertSame($thread->id, $secondReply->parent_id);

        // Students cannot moderate.
        $this->actingAs($studentUser)
            ->post(route('lms.discussions.moderate', $thread))
            ->assertForbidden();
        $this->assertSame('visible', $thread->fresh()->status);

        // A moderator hides the thread; participants no longer see it.
        $this->actingAs($moderator)
            ->post(route('lms.discussions.moderate', $thread))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('hidden', $thread->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'lms.discussion_moderated')->exists());

        $this->actingAs($studentUser)
            ->get(route('lms.discussions.index', $course))
            ->assertOk()
            ->assertSee('Welcome announcement')
            ->assertDontSee('UNIQUE-THREAD-ALPHA');

        // Replies cannot be posted to a hidden thread by participants.
        $this->actingAs($studentUser)
            ->post(route('lms.discussions.reply', $thread), ['body' => 'Still here?'])
            ->assertForbidden();

        // Moderators still see hidden threads and can restore them.
        $this->actingAs($moderator)
            ->get(route('lms.discussions.index', $course))
            ->assertOk()
            ->assertSee('UNIQUE-THREAD-ALPHA')
            ->assertSee('Hidden');

        $this->actingAs($moderator)
            ->post(route('lms.discussions.moderate', $thread))
            ->assertRedirect();
        $this->assertSame('visible', $thread->fresh()->status);

        $this->actingAs($studentUser)
            ->get(route('lms.discussions.index', $course))
            ->assertOk()
            ->assertSee('UNIQUE-THREAD-ALPHA');

        // Validation rejects empty threads and replies.
        $this->actingAs($studentUser)
            ->post(route('lms.discussions.store', $course), ['title' => '', 'body' => ''])
            ->assertSessionHasErrors(['title', 'body']);
        $this->actingAs($studentUser)
            ->post(route('lms.discussions.reply', $thread), ['body' => ''])
            ->assertSessionHasErrors('body');

        // A moderator from another school cannot touch this school's course or discussions.
        $otherSchool = School::factory()->create();
        $otherModerator = $this->userWithRole($otherSchool, 'external_instructor');
        $this->actingAs($otherModerator)->get(route('lms.discussions.index', $course))->assertNotFound();
        $this->actingAs($otherModerator)->post(route('lms.discussions.moderate', $thread))->assertNotFound();
        $this->assertSame('visible', $thread->fresh()->status);

        // Draft courses are not open to participants.
        $draft = Course::factory()->create(['school_id' => $school->id]);
        $this->actingAs($studentUser)->get(route('lms.discussions.index', $draft))->assertForbidden();
    }

    public function test_course_certificate_is_issued_on_completion_and_viewable_and_publicly_verifiable(): void
    {
        $this->seedAccessControl();

        ['school' => $school, 'course' => $course, 'student' => $student, 'studentUser' => $studentUser, 'teacherUser' => $teacherUser] = $this->makeCourseWithParticipants();

        $lesson = Lesson::query()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Lesson one',
            'content' => 'Introductory content',
            'lesson_type' => 'text',
            'position' => 1,
            'is_published' => true,
        ]);

        Lesson::query()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => 'Lesson two',
            'content' => 'Second lesson',
            'lesson_type' => 'text',
            'position' => 2,
            'is_published' => true,
        ]);

        // Completing the first lesson does not issue a certificate yet.
        $this->actingAs($studentUser)
            ->post(route('lms.lessons.complete', $lesson))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(0, CourseCertificate::withoutGlobalScopes()->count());

        // Completing every published lesson issues one certificate, and repeat completion does not duplicate it.
        $second = Lesson::withoutGlobalScopes()->where('title', 'Lesson two')->firstOrFail();
        $this->actingAs($studentUser)
            ->post(route('lms.lessons.complete', $second))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->actingAs($studentUser)
            ->post(route('lms.lessons.complete', $second))
            ->assertRedirect();

        $this->assertSame(1, CourseCertificate::withoutGlobalScopes()->count());
        $certificate = CourseCertificate::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($student->id, $certificate->student_id);
        $this->assertSame($course->id, $certificate->course_id);
        $this->assertStringStartsWith('CRS-', $certificate->certificate_number);
        $this->assertNotEmpty($certificate->verification_code);
        $this->assertNotNull($certificate->issued_at);

        // The course overview links to the certificate.
        $this->actingAs($studentUser)
            ->get(route('lms.courses.show', $course))
            ->assertOk()
            ->assertSee($certificate->certificate_number)
            ->assertSee(route('lms.course-certificates.show', $certificate), false);

        // The owning student can view the certificate.
        $this->actingAs($studentUser)
            ->get(route('lms.course-certificates.show', $certificate))
            ->assertOk()
            ->assertSee('Certificate of Course Completion')
            ->assertSee($student->fullName())
            ->assertSee($course->title)
            ->assertSee($certificate->verification_code);

        // The course instructor and school administrator can view it.
        $this->actingAs($teacherUser)
            ->get(route('lms.course-certificates.show', $certificate))
            ->assertOk();
        $admin = $this->userWithRole($school, 'school_admin');
        $this->actingAs($admin)
            ->get(route('lms.course-certificates.show', $certificate))
            ->assertOk();

        // Another student in the same school cannot view it.
        $otherStudentUser = $this->userWithRole($school, 'student');
        $this->actingAs($otherStudentUser)
            ->get(route('lms.course-certificates.show', $certificate))
            ->assertForbidden();

        // Public verification works by certificate number or verification code and does not require sign-in.
        $this->get(route('public.verify', $certificate->certificate_number))
            ->assertOk()
            ->assertSee('Certificate verified')
            ->assertSee($student->fullName())
            ->assertSee($course->title);

        $this->get(route('public.verify', $certificate->verification_code))
            ->assertOk()
            ->assertSee('Certificate verified')
            ->assertSee($certificate->certificate_number);

        $this->get(route('public.verify', 'DOES-NOT-EXIST'))
            ->assertOk()
            ->assertSee('Certificate not found');

        // Another school's administrator cannot view or verify through the tenant route.
        $otherSchool = School::factory()->create();
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');
        $this->actingAs($otherAdmin)
            ->get(route('lms.course-certificates.show', $certificate))
            ->assertNotFound();
    }
}
