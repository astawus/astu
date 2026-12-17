<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\NotificationOutbox;
use App\Models\Payment;
use App\Models\School;
use App\Models\User;
use App\Notifications\AbsenceRecordedNotification;
use App\Notifications\AnnouncementPublishedNotification;
use App\Notifications\PaymentRejectedNotification;
use App\Notifications\PaymentVerifiedNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotificationInboxTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_absence_creates_idempotent_in_app_notifications_for_linked_accounts(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);
        $parentUser = $this->userWithRole($school, 'parent');
        $guardian = Guardian::factory()->verified()->create(['user_id' => $parentUser->id]);
        $student->guardians()->attach($guardian->id, ['relationship' => 'mother', 'is_primary' => true]);

        // A guardian account linked to a different school must never receive this school's notification.
        $otherSchool = School::factory()->create();
        $foreignParent = $this->userWithRole($otherSchool, 'parent');
        $foreignGuardian = Guardian::factory()->create(['user_id' => $foreignParent->id]);
        $student->guardians()->attach($foreignGuardian->id, ['relationship' => 'aunt', 'is_primary' => false]);

        $payload = [
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$student->id => 'absent'],
        ];

        $this->actingAs($admin)
            ->post(route('attendance.store'), $payload)
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, '2 in-app notification(s) created'));

        $studentNotification = $studentUser->notifications()->firstOrFail();
        $parentNotification = $parentUser->notifications()->firstOrFail();

        $this->assertSame(AbsenceRecordedNotification::class, $studentNotification->type);
        $this->assertSame(AbsenceRecordedNotification::class, $parentNotification->type);
        $this->assertSame('attendance', $studentNotification->data['category']);
        $this->assertSame($school->id, $studentNotification->data['school_id']);
        $this->assertSame('/portal/student/attendance', $studentNotification->data['url']);
        $this->assertSame('/portal/parent/children/'.$student->id.'/attendance', $parentNotification->data['url']);
        $this->assertStringContainsString($student->fullName(), $parentNotification->data['body']);
        $this->assertSame(0, $foreignParent->notifications()->count());

        // Exactly one SMS outbox row and one in-app notification per linked account; re-submission is idempotent.
        $this->assertSame(1, NotificationOutbox::withoutGlobalScopes()->count());

        $this->actingAs($admin)->post(route('attendance.store'), $payload)->assertRedirect();

        $this->assertSame(1, NotificationOutbox::withoutGlobalScopes()->count());
        $this->assertSame(1, $studentUser->notifications()->count());
        $this->assertSame(1, $parentUser->notifications()->count());

        // Disabling absence alerts suppresses both SMS and in-app absence notifications.
        $school->update(['settings' => array_merge($school->settings ?? [], ['attendance_absence_alert' => false])]);
        $secondStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $secondUser = $this->studentUser($school, $secondStudent);

        $this->actingAs($admin)->post(route('attendance.store'), [
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$secondStudent->id => 'absent'],
        ])->assertRedirect();

        $this->assertSame(0, $secondUser->notifications()->count());
    }

    public function test_announcement_notifications_respect_audience_publish_state_and_school_isolation(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();

        $admin = $this->userWithRole($school, 'school_admin');
        $teacher = $this->userWithRole($school, 'teacher');
        $student = $this->userWithRole($school, 'student');
        $parent = $this->userWithRole($school, 'parent');
        $suspended = $this->userWithRole($school, 'teacher', ['status' => 'suspended']);
        $foreignTeacher = $this->userWithRole($otherSchool, 'teacher');

        // Student-targeted published announcement notifies only active students (not the author).
        $this->actingAs($admin)->post(route('announcements.store'), [
            'title' => 'STUDENT-ONLY-NOTICE',
            'body' => 'Bring your lab manuals tomorrow.',
            'audience' => 'students',
            'is_published' => 1,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(1, $student->notifications()->count());
        $this->assertSame(0, $teacher->notifications()->count());
        $this->assertSame(0, $parent->notifications()->count());
        $this->assertSame(0, $admin->notifications()->count());
        $this->assertSame(0, $foreignTeacher->notifications()->count());

        $notice = $student->notifications()->firstOrFail();
        $this->assertSame(AnnouncementPublishedNotification::class, $notice->type);
        $this->assertSame('announcement', $notice->data['category']);
        $this->assertStringContainsString('STUDENT-ONLY-NOTICE', $notice->data['title']);

        // Staff-targeted announcement reaches the teacher but not the student, parent or suspended account.
        $this->actingAs($admin)->post(route('announcements.store'), [
            'title' => 'STAFF-MEETING-NOTICE',
            'body' => 'Staff meeting at 4pm.',
            'audience' => 'staff',
            'is_published' => 1,
        ])->assertRedirect();

        $this->assertSame(1, $teacher->notifications()->count());
        $this->assertSame(1, $student->notifications()->count());
        $this->assertSame(0, $parent->notifications()->count());
        $this->assertSame(0, $suspended->notifications()->count());

        // Draft announcements create no notifications until published.
        $this->actingAs($admin)->post(route('announcements.store'), [
            'title' => 'DRAFT-NOTICE',
            'body' => 'Not published yet.',
            'audience' => 'public',
            'is_published' => 0,
        ])->assertRedirect();

        $draft = Announcement::withoutGlobalScopes()->where('title', 'DRAFT-NOTICE')->firstOrFail();
        $before = $teacher->notifications()->count();

        $this->actingAs($admin)->put(route('announcements.update', $draft), [
            'title' => 'DRAFT-NOTICE',
            'body' => 'Now published.',
            'audience' => 'public',
            'is_published' => 1,
        ])->assertRedirect();

        $this->assertSame($before + 1, $teacher->notifications()->count());
        $this->assertSame(1, $parent->notifications()->count());
        $this->assertSame(2, $student->notifications()->count());
        $this->assertSame(0, $foreignTeacher->notifications()->count());

        // Editing an already-published announcement does not duplicate notifications.
        $this->actingAs($admin)->put(route('announcements.update', $draft), [
            'title' => 'DRAFT-NOTICE EDITED',
            'body' => 'Edited after publication.',
            'audience' => 'public',
            'is_published' => 1,
        ])->assertRedirect();

        $this->assertSame($before + 1, $teacher->notifications()->count());
        $this->assertSame(1, $parent->notifications()->count());
    }

    public function test_payment_verification_and_rejection_notify_linked_portal_accounts(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $structure = $this->academicSetup($school);
        $officer = $this->userWithRole($school, 'finance_officer');

        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $studentUser = $this->studentUser($school, $student);
        $parentUser = $this->userWithRole($school, 'parent');
        $guardian = Guardian::factory()->verified()->create(['user_id' => $parentUser->id]);
        $student->guardians()->attach($guardian->id, ['relationship' => 'father', 'is_primary' => true]);
        $foreignParent = $this->userWithRole($otherSchool, 'parent');
        $foreignGuardian = Guardian::factory()->create(['user_id' => $foreignParent->id]);
        $student->guardians()->attach($foreignGuardian->id, ['relationship' => 'uncle', 'is_primary' => false]);

        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 1000,
            'amount_paid' => 0,
            'balance' => 1000,
            'status' => 'unpaid',
            'invoice_number' => 'INV-NOTIFY-001',
        ]);

        $pending = Payment::factory()->create([
            'school_id' => $school->id,
            'invoice_id' => $invoice->id,
            'student_id' => $student->id,
            'amount' => 400,
            'status' => 'pending',
            'reference' => 'REF-NOTIFY-001',
        ]);

        // A pending submission is not a verified payment and generates no finance notification yet.
        $this->assertSame(0, $studentUser->notifications()->count());

        $this->actingAs($officer)
            ->post(route('finance.payments.verify', $pending))
            ->assertRedirect()
            ->assertSessionHas('success');

        $studentNotice = $studentUser->notifications()->firstOrFail();
        $parentNotice = $parentUser->notifications()->firstOrFail();
        $this->assertSame(PaymentVerifiedNotification::class, $studentNotice->type);
        $this->assertSame('finance', $studentNotice->data['category']);
        $this->assertStringContainsString('400.00 ETB', $studentNotice->data['body']);
        $this->assertStringContainsString('INV-NOTIFY-001', $parentNotice->data['body']);
        $this->assertSame('/portal/student/invoices/'.$invoice->id, $studentNotice->data['url']);
        $this->assertSame('/portal/parent/children/'.$student->id.'/invoices/'.$invoice->id, $parentNotice->data['url']);
        $this->assertSame(0, $foreignParent->notifications()->count());

        $rejected = Payment::factory()->create([
            'school_id' => $school->id,
            'invoice_id' => $invoice->id,
            'student_id' => $student->id,
            'amount' => 100,
            'status' => 'pending',
            'reference' => 'REF-NOTIFY-002',
        ]);

        $this->actingAs($officer)
            ->post(route('finance.payments.reject', $rejected), ['rejection_reason' => 'Transaction reference not found.'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $rejectedNotice = $studentUser->notifications()
            ->where('type', PaymentRejectedNotification::class)
            ->firstOrFail();

        $this->assertStringContainsString('Transaction reference not found.', $rejectedNotice->data['body']);
        $this->assertSame(2, $parentUser->notifications()->count());
        $this->assertSame(0, $foreignParent->notifications()->count());
    }

    public function test_inbox_lists_only_own_notifications_and_supports_read_actions(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $student = $this->userWithRole($school, 'student');
        $other = $this->userWithRole($school, 'teacher');

        $this->get(route('notifications.index'))->assertRedirect(route('login'));

        $student->notify(new AnnouncementPublishedNotification(
            'FIRST-UNREAD',
            'First body text.',
            'all',
            $school->id,
            1,
        ));
        $student->notify(new AnnouncementPublishedNotification(
            'SECOND-READ',
            'Second body text.',
            'all',
            $school->id,
            2,
        ));

        $first = $student->notifications()->where('data', 'like', '%FIRST-UNREAD%')->firstOrFail();
        $second = $student->notifications()->where('data', 'like', '%SECOND-READ%')->firstOrFail();
        $second->markAsRead();

        $this->actingAs($student)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('FIRST-UNREAD')
            ->assertSee('SECOND-READ')
            ->assertSee('1 unread')
            ->assertSee('All (2)')
            ->assertSee('Unread (1)');

        $this->actingAs($student)
            ->get(route('notifications.index', ['filter' => 'unread']))
            ->assertOk()
            ->assertSee('FIRST-UNREAD')
            ->assertDontSee('SECOND-READ');

        // Another user cannot read or open someone else's notification.
        $this->actingAs($other)
            ->get(route('notifications.open', $first->id))
            ->assertNotFound();
        $this->actingAs($other)
            ->post(route('notifications.read', $first->id))
            ->assertNotFound();
        $this->assertNull($first->fresh()->read_at);

        // Marking one as read and then all as read.
        $this->actingAs($student)
            ->post(route('notifications.read', $first->id))
            ->assertRedirect();
        $this->assertNotNull($first->fresh()->read_at);

        $student->notify(new AnnouncementPublishedNotification(
            'THIRD-UNREAD',
            'Third body text.',
            'all',
            $school->id,
            3,
        ));

        $this->actingAs($student)
            ->post(route('notifications.read-all'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, $student->unreadNotifications()->count());

        // Opening a notification with a safe internal URL marks it read and redirects there;
        // external/absolute URLs are ignored and fall back to the inbox.
        $student->notify(new AbsenceRecordedNotification(
            'Test Student',
            '01 Jan 2026',
            'Mathematics',
            $school->name,
            '/portal/student/attendance',
            $school->id,
            'absence:open-test',
        ));
        $openable = $student->notifications()
            ->where('type', AbsenceRecordedNotification::class)
            ->firstOrFail();

        $this->actingAs($student)
            ->get(route('notifications.open', $openable->id))
            ->assertRedirect('/portal/student/attendance');
        $this->assertNotNull($openable->fresh()->read_at);

        $student->notify(new AbsenceRecordedNotification(
            'Test Student',
            '02 Jan 2026',
            'Mathematics',
            $school->name,
            'https://example.invalid/phishing',
            $school->id,
            'absence:unsafe-url',
        ));
        $unsafe = $student->notifications()
            ->where('data', 'like', '%example.invalid%')
            ->firstOrFail();

        $this->actingAs($student)
            ->get(route('notifications.open', $unsafe->id))
            ->assertRedirect(route('notifications.index'));
        $this->assertNotNull($unsafe->fresh()->read_at);
    }
}
