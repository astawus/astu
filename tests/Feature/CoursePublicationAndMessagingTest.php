<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\School;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CoursePublicationAndMessagingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_course_publication_requires_approval_with_rejection_resubmission_unpublish_and_tenant_isolation(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $setup = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $studentUser = $this->studentUser($school, $student);

        $teacherUser = $this->userWithRole($school, 'teacher');
        $teacher = Teacher::factory()->forSchool($school)->create(['user_id' => $teacherUser->id]);
        $instructorUser = $this->userWithRole($school, 'instructor');
        $principal = $this->userWithRole($school, 'principal');
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $this->assertTrue($principal->hasPermission('lms.courses.publish'));
        $this->assertFalse($instructorUser->hasPermission('lms.courses.publish'));
        $this->assertTrue($teacherUser->hasPermission('lms.courses.create'));

        $this->actingAs($teacherUser)
            ->post(route('lms.courses.store'), [
                'title' => 'Algebra Basics',
                'code' => 'ALG-57',
                'course_type' => 'supplementary',
                'is_free' => 1,
                'price' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $course = Course::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('code', 'ALG-57')
            ->firstOrFail();

        $this->assertSame('draft', $course->status);
        $this->assertSame($teacher->id, $course->instructor_id);

        // Teachers and instructors cannot approve publication directly.
        $this->actingAs($teacherUser)
            ->post(route('lms.courses.approve', $course))
            ->assertForbidden();
        $this->actingAs($instructorUser)
            ->post(route('lms.courses.approve', $course))
            ->assertForbidden();
        $this->assertSame('draft', $course->fresh()->status);

        // Cross-school staff cannot submit or review the course.
        foreach (['submit', 'approve', 'reject', 'unpublish'] as $action) {
            $this->actingAs($otherAdmin)
                ->post(route("lms.courses.{$action}", $course), ['note' => 'Cross-school review'])
                ->assertNotFound();
        }

        // The owning teacher submits the draft for approval.
        $this->actingAs($teacherUser)
            ->post(route('lms.courses.submit', $course))
            ->assertRedirect()
            ->assertSessionHas('success');

        $course->refresh();
        $this->assertSame('pending', $course->status);
        $this->assertSame($teacherUser->id, $course->submitted_by);
        $this->assertNotNull($course->submitted_at);
        $this->assertNull($course->approved_by);
        $this->assertNull($course->approved_at);
        $this->assertNull($course->publication_note);
        $this->assertTrue(AuditLog::query()->where('action', 'lms.course_submitted_for_publication')->exists());

        // Pending courses are not visible to students or the public.
        $this->actingAs($studentUser)
            ->get(route('lms.courses.show', $course))
            ->assertForbidden();

        // Status guards reject actions that do not match the current workflow state.
        $this->actingAs($principal)
            ->post(route('lms.courses.unpublish', $course))
            ->assertSessionHas('error');
        $this->assertSame('pending', $course->fresh()->status);

        // Reviewers see the approval controls.
        $this->actingAs($principal)
            ->get(route('lms.courses.show', $course))
            ->assertOk()
            ->assertSee('Publication approval')
            ->assertSee('Approve and publish')
            ->assertSee(route('lms.courses.approve', $course), false)
            ->assertSee(route('lms.courses.reject', $course), false);

        // Rejection requires a note and returns the course to draft.
        $this->actingAs($principal)
            ->post(route('lms.courses.reject', $course), ['note' => ''])
            ->assertSessionHasErrors('note');
        $this->assertSame('pending', $course->fresh()->status);

        $this->actingAs($principal)
            ->post(route('lms.courses.reject', $course), ['note' => 'Add learning objectives before publishing.'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $course->refresh();
        $this->assertSame('draft', $course->status);
        $this->assertSame('Add learning objectives before publishing.', $course->publication_note);
        $this->assertNull($course->approved_by);
        $this->assertNull($course->published_at);
        $this->assertTrue(AuditLog::query()->where('action', 'lms.course_publication_rejected')->exists());

        $this->actingAs($principal)
            ->post(route('lms.courses.approve', $course))
            ->assertSessionHas('error');
        $this->assertSame('draft', $course->fresh()->status);

        $this->actingAs($teacherUser)
            ->get(route('lms.courses.show', $course))
            ->assertOk()
            ->assertSee('Publication review note:')
            ->assertSee('Add learning objectives before publishing.');

        // Resubmission clears the prior review note, then the principal approves it.
        $this->actingAs($teacherUser)
            ->post(route('lms.courses.submit', $course))
            ->assertRedirect()
            ->assertSessionHas('success');

        $course->refresh();
        $this->assertSame('pending', $course->status);
        $this->assertNull($course->publication_note);

        $this->actingAs($principal)
            ->post(route('lms.courses.approve', $course))
            ->assertRedirect()
            ->assertSessionHas('success');

        $course->refresh();
        $this->assertSame('published', $course->status);
        $this->assertSame($principal->id, $course->approved_by);
        $this->assertNotNull($course->approved_at);
        $this->assertNotNull($course->published_at);
        $this->assertTrue(AuditLog::query()->where('action', 'lms.course_publication_approved')->exists());

        $this->actingAs($studentUser)
            ->get(route('lms.courses.show', $course))
            ->assertOk()
            ->assertSee('Algebra Basics');
        $this->actingAs($studentUser)
            ->get(route('lms.courses.index'))
            ->assertOk()
            ->assertSee('Algebra Basics');

        // Teachers cannot unpublish; publishing reviewers can.
        $this->actingAs($teacherUser)
            ->post(route('lms.courses.unpublish', $course))
            ->assertForbidden();

        $this->actingAs($principal)
            ->post(route('lms.courses.unpublish', $course))
            ->assertRedirect()
            ->assertSessionHas('success');

        $course->refresh();
        $this->assertSame('archived', $course->status);
        $this->assertNull($course->published_at);
        $this->assertTrue(AuditLog::query()->where('action', 'lms.course_unpublished')->exists());

        $this->actingAs($studentUser)
            ->get(route('lms.courses.show', $course))
            ->assertForbidden();

        // Archived courses can be resubmitted for approval again.
        $this->actingAs($teacherUser)
            ->post(route('lms.courses.submit', $course))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('pending', $course->fresh()->status);

        // Instructors can manage and submit their own drafts but still cannot approve them.
        $this->actingAs($instructorUser)
            ->post(route('lms.courses.store'), [
                'title' => 'Geometry Review',
                'code' => 'GEO-57',
                'course_type' => 'supplementary',
                'is_free' => 1,
                'price' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $instructorCourse = Course::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('code', 'GEO-57')
            ->firstOrFail();

        $this->actingAs($instructorUser)
            ->post(route('lms.courses.submit', $instructorCourse))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('pending', $instructorCourse->fresh()->status);

        $this->actingAs($instructorUser)
            ->post(route('lms.courses.approve', $instructorCourse))
            ->assertForbidden();
    }

    public function test_messaging_recipients_are_restricted_by_role_assignment_and_oversight_is_audited(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $setup = $this->academicSetup($school);

        $otherSectionName = collect(['A', 'B', 'C', 'D'])
            ->first(fn (string $name) => $name !== $setup['section']->name);
        $sectionB = Section::factory()->forGrade($setup['grade'])->create(['name' => $otherSectionName]);

        $teacherUser = $this->userWithRole($school, 'teacher', ['name' => 'Teacher Assigned']);
        $teacher = Teacher::factory()->forSchool($school)->create(['user_id' => $teacherUser->id]);
        TeacherAssignment::query()->create([
            'school_id' => $school->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $setup['subject']->id,
            'grade_level_id' => $setup['grade']->id,
            'section_id' => $setup['section']->id,
            'academic_year_id' => $setup['year']->id,
        ]);

        $unassignedTeacherUser = $this->userWithRole($school, 'teacher', ['name' => 'Teacher Unassigned']);
        Teacher::factory()->forSchool($school)->create(['user_id' => $unassignedTeacherUser->id]);

        $courseInstructorUser = $this->userWithRole($school, 'instructor', ['name' => 'Teacher Course']);
        $courseInstructor = Teacher::factory()->forSchool($school)->create(['user_id' => $courseInstructorUser->id]);

        $librarian = $this->userWithRole($school, 'librarian', ['name' => 'Librarian Staff']);
        $inactiveLibrarian = $this->userWithRole($school, 'librarian', ['name' => 'Inactive Staff', 'status' => 'inactive']);
        $principal = $this->userWithRole($school, 'principal', ['name' => 'Principal Oversight']);
        $otherSchoolTeacher = $this->userWithRole($otherSchool, 'teacher', ['name' => 'Other School Teacher']);

        $studentA = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $setup['section']);
        $studentAUser = $this->studentUser($school, $studentA);
        $studentAUser->update(['name' => 'Student Alpha']);

        $studentB = $this->enrolledStudent($school, $setup['year'], $setup['grade'], $sectionB);
        $studentBUser = $this->studentUser($school, $studentB);
        $studentBUser->update(['name' => 'Student Beta']);

        $parentAUser = $this->userWithRole($school, 'parent', ['name' => 'Parent Alpha']);
        $guardianA = Guardian::factory()->create(['user_id' => $parentAUser->id]);
        $studentA->guardians()->attach($guardianA->id, [
            'relationship' => 'Mother',
            'is_primary' => true,
            'is_emergency' => false,
        ]);

        $parentBUser = $this->userWithRole($school, 'parent', ['name' => 'Parent Beta']);
        $guardianB = Guardian::factory()->create(['user_id' => $parentBUser->id]);
        $studentB->guardians()->attach($guardianB->id, [
            'relationship' => 'Father',
            'is_primary' => true,
            'is_emergency' => false,
        ]);

        $course = Course::factory()->published()->create([
            'school_id' => $school->id,
            'instructor_id' => $courseInstructor->id,
            'title' => 'Physics Foundations',
            'code' => 'PHY-57',
        ]);
        CourseEnrollment::factory()->create([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'student_id' => $studentA->id,
            'status' => 'active',
        ]);

        // Student sees only assigned teachers and enrolled-course instructors.
        $studentRecipients = $this->actingAs($studentAUser)
            ->get(route('messages.create'))
            ->assertOk()
            ->assertSee('Teacher Assigned')
            ->assertSee('Teacher Course')
            ->assertDontSee('Teacher Unassigned')
            ->assertDontSee('Librarian Staff')
            ->assertDontSee('Principal Oversight')
            ->assertDontSee('Parent Beta');

        $this->assertStringContainsString('Student Alpha', $studentRecipients->getContent());

        // Students cannot message unassigned staff, even alongside an authorized recipient.
        $this->actingAs($studentAUser)
            ->post(route('messages.store'), [
                'subject' => 'Unauthorized recipient',
                'body' => 'This should not be sent.',
                'recipients' => [$unassignedTeacherUser->id],
            ])
            ->assertSessionHasErrors('recipients');

        $this->actingAs($studentAUser)
            ->post(route('messages.store'), [
                'subject' => 'Mixed recipients',
                'body' => 'This should not be sent.',
                'recipients' => [$teacherUser->id, $unassignedTeacherUser->id],
            ])
            ->assertSessionHasErrors('recipients');

        $this->actingAs($studentAUser)
            ->post(route('messages.store'), [
                'subject' => 'Inactive recipient',
                'body' => 'This should not be sent.',
                'recipients' => [$inactiveLibrarian->id],
            ])
            ->assertSessionHasErrors('recipients');

        $this->assertSame(0, MessageThread::query()->count());

        // Cross-school users are ignored, and the allowed same-school recipient is added.
        $this->actingAs($studentAUser)
            ->post(route('messages.store'), [
                'subject' => 'Homework question',
                'body' => 'Please explain question 4.',
                'recipients' => [$teacherUser->id, $otherSchoolTeacher->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $thread = MessageThread::query()->firstOrFail();
        $this->assertSame($school->id, $thread->school_id);
        $this->assertDatabaseHas('message_participants', [
            'message_thread_id' => $thread->id,
            'user_id' => $studentAUser->id,
        ]);
        $this->assertDatabaseHas('message_participants', [
            'message_thread_id' => $thread->id,
            'user_id' => $teacherUser->id,
        ]);
        $this->assertDatabaseMissing('message_participants', [
            'message_thread_id' => $thread->id,
            'user_id' => $otherSchoolTeacher->id,
        ]);
        $this->assertTrue(AuditLog::query()->where('action', 'message.thread_created')->exists());

        // Student B is in another section and is not authorized to contact this teacher.
        $this->actingAs($studentBUser)
            ->get(route('messages.create'))
            ->assertOk()
            ->assertDontSee('Teacher Assigned');

        // Teachers see colleagues and their authorized students/guardians, but not unrelated students.
        $this->actingAs($teacherUser)
            ->get(route('messages.create'))
            ->assertOk()
            ->assertSee('Librarian Staff')
            ->assertSee('Student Alpha')
            ->assertDontSee('Student Beta')
            ->assertSee('Parent Alpha')
            ->assertDontSee('Parent Beta');

        $this->actingAs($teacherUser)
            ->post(route('messages.store'), [
                'subject' => 'Unauthorized student',
                'body' => 'This should not be sent.',
                'recipients' => [$studentBUser->id],
            ])
            ->assertSessionHasErrors('recipients');

        $this->actingAs($teacherUser)
            ->post(route('messages.store'), [
                'subject' => 'Lesson feedback',
                'body' => 'Great work this week.',
                'recipients' => [$studentAUser->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, MessageThread::query()->count());

        // Parents see their children's teachers and school oversight, not unrelated users.
        $this->actingAs($parentAUser)
            ->get(route('messages.create'))
            ->assertOk()
            ->assertSee('Teacher Assigned')
            ->assertSee('Teacher Course')
            ->assertSee('Principal Oversight')
            ->assertDontSee('Teacher Unassigned')
            ->assertDontSee('Librarian Staff')
            ->assertDontSee('Parent Beta');

        $this->actingAs($parentAUser)
            ->post(route('messages.store'), [
                'subject' => 'Unauthorized teacher',
                'body' => 'This should not be sent.',
                'recipients' => [$unassignedTeacherUser->id],
            ])
            ->assertSessionHasErrors('recipients');

        $this->actingAs($parentAUser)
            ->post(route('messages.store'), [
                'subject' => 'Parent teacher meeting',
                'body' => 'Can we meet on Friday?',
                'recipients' => [$teacherUser->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(3, MessageThread::query()->count());

        // Principals have school-wide oversight recipient access and can review private threads read-only.
        $this->actingAs($principal)
            ->get(route('messages.create'))
            ->assertOk()
            ->assertSee('Student Alpha')
            ->assertSee('Student Beta')
            ->assertSee('Parent Beta')
            ->assertDontSee('Inactive Staff')
            ->assertDontSee('Other School Teacher');

        $replyCountBefore = Message::query()->count();

        $this->actingAs($principal)
            ->get(route('messages.show', $thread))
            ->assertOk()
            ->assertSee('Homework question')
            ->assertSee('Only conversation participants can reply to this thread.');

        $this->assertTrue(AuditLog::query()->where('action', 'message.thread_oversight_viewed')->exists());

        $this->actingAs($principal)
            ->post(route('messages.reply', $thread), ['body' => 'Oversight reply should be blocked.'])
            ->assertForbidden();
        $this->assertSame($replyCountBefore, Message::query()->count());

        // Unrelated same-school users cannot read the thread, and other schools cannot reach it.
        $this->actingAs($parentBUser)
            ->get(route('messages.show', $thread))
            ->assertForbidden();
        $this->actingAs($this->userWithRole($otherSchool, 'principal'))
            ->get(route('messages.show', $thread))
            ->assertNotFound();
        $this->actingAs($librarian)
            ->get(route('messages.show', $thread))
            ->assertForbidden();
    }
}
