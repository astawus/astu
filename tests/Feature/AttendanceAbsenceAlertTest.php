<?php

namespace Tests\Feature;

use App\Jobs\SendSmsJob;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Guardian;
use App\Models\NotificationOutbox;
use App\Models\School;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AttendanceAbsenceAlertTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_absence_alert_is_queued_only_for_verified_guardians_and_is_idempotent(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);

        $absent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $present = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $unverified = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $verifiedGuardian = Guardian::factory()->verified()->create(['phone' => '+251911000001']);
        $absent->guardians()->attach($verifiedGuardian->id, ['relationship' => 'father', 'is_primary' => true]);

        $unverifiedGuardian = Guardian::factory()->create(['phone' => '+251911000002']);
        $unverified->guardians()->attach($unverifiedGuardian->id, ['relationship' => 'mother', 'is_primary' => true]);

        $payload = [
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'session_label' => 'Period 1',
            'statuses' => [
                $absent->id => 'absent',
                $present->id => 'present',
                $unverified->id => 'absent',
            ],
        ];

        $this->actingAs($admin)
            ->post(route('attendance.store'), $payload)
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, '1 absence alert(s) queued'));

        $session = AttendanceSession::query()->latest('id')->firstOrFail();

        Queue::assertPushed(SendSmsJob::class, 1);

        $outbox = NotificationOutbox::withoutGlobalScopes()->get();
        $this->assertCount(1, $outbox);

        $message = $outbox->first();
        $this->assertSame($school->id, $message->school_id);
        $this->assertSame('attendance.absence', $message->event_type);
        $this->assertSame($verifiedGuardian->phone, $message->recipient_phone);
        $this->assertSame(NotificationOutbox::STATUS_QUEUED, $message->status);
        $this->assertStringContainsString($absent->fullName(), $message->body);
        $this->assertSame(
            "absence:{$school->id}:{$absent->id}:".today()->toDateString().":{$session->id}:{$structure['subject']->id}",
            $message->idempotency_key,
        );

        // Re-submitting the same register must not create a duplicate alert.
        $this->actingAs($admin)->post(route('attendance.store'), $payload)->assertRedirect();

        $this->assertSame(1, NotificationOutbox::withoutGlobalScopes()->count());
        Queue::assertPushed(SendSmsJob::class, 1);
    }

    public function test_approved_correction_to_present_cancels_the_queued_absence_alert(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $guardian = Guardian::factory()->verified()->create();
        $student->guardians()->attach($guardian->id, ['relationship' => 'mother', 'is_primary' => true]);

        $this->actingAs($admin)->post(route('attendance.store'), [
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$student->id => 'absent'],
        ])->assertRedirect();

        $record = AttendanceRecord::query()->where('student_id', $student->id)->firstOrFail();

        $this->actingAs($admin)->post(route('attendance.corrections.store', $record), [
            'new_status' => 'present',
            'reason' => 'The student was marked absent in error; the register was corrected.',
        ])->assertRedirect();

        $correction = AttendanceCorrection::query()->latest('id')->firstOrFail();
        $this->assertSame('pending', $correction->status);

        $this->actingAs($admin)->post(route('attendance.corrections.review', $correction), [
            'decision' => 'approved',
            'review_remarks' => 'Confirmed with the class teacher.',
        ])->assertRedirect();

        $this->assertSame('present', $record->fresh()->status);
        $this->assertSame('approved', $correction->fresh()->status);

        $message = NotificationOutbox::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(NotificationOutbox::STATUS_CANCELLED, $message->status);
    }

    public function test_absence_alerts_are_suppressed_when_the_school_disables_them(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create([
            'settings' => ['attendance_absence_alert' => false],
        ]);
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $guardian = Guardian::factory()->verified()->create();
        $student->guardians()->attach($guardian->id, ['relationship' => 'mother', 'is_primary' => true]);

        $this->actingAs($admin)->post(route('attendance.store'), [
            'section_id' => $structure['section']->id,
            'subject_id' => $structure['subject']->id,
            'date' => today()->toDateString(),
            'statuses' => [$student->id => 'absent'],
        ])->assertRedirect()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, '0 absence alert(s) queued'));

        $this->assertSame(0, NotificationOutbox::withoutGlobalScopes()->count());
        Queue::assertNotPushed(SendSmsJob::class);
    }

    public function test_sms_job_records_pending_configuration_instead_of_faking_delivery(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $guardian = Guardian::factory()->verified()->create();
        $student->guardians()->attach($guardian->id, ['relationship' => 'father', 'is_primary' => true]);

        $message = NotificationOutbox::withoutGlobalScopes()->create([
            'school_id' => $school->id,
            'event_type' => 'attendance.absence',
            'idempotency_key' => 'absence:test:1',
            'channel' => 'sms',
            'recipient_name' => $guardian->full_name,
            'recipient_phone' => $guardian->phone,
            'body' => 'Absence notice',
            'status' => NotificationOutbox::STATUS_QUEUED,
            'attempts' => 0,
            'max_attempts' => 3,
            'available_at' => now(),
        ]);

        SendSmsJob::dispatchSync($message->id);

        $message->refresh();
        $this->assertSame(NotificationOutbox::STATUS_PENDING_CONFIGURATION, $message->status);
        $this->assertNotNull($message->last_error);
        $this->assertNull($message->provider_message_id);

        $this->assertDatabaseHas('sms_logs', [
            'notification_outbox_id' => $message->id,
            'status' => NotificationOutbox::STATUS_PENDING_CONFIGURATION,
        ]);
    }
}
