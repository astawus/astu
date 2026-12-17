<?php

namespace Tests\Feature;

use App\Mail\SchoolNotificationMail;
use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\NotificationTemplate;
use App\Models\School;
use App\Services\Email\EmailManager;
use App\Services\Email\EmailNotifier;
use App\Services\SchoolProvisioner;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class EmailChannelTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_email_template_and_test_email_are_managed_school_scoped_and_honestly_unconfigured(): void
    {
        $this->seedAccessControl();

        config([
            'mail.default' => 'log',
            'mail.from.address' => 'school@example.test',
        ]);

        $school = School::factory()->create(['official_email' => 'office@example.test']);
        $admin = $this->userWithRole($school, 'school_admin');
        $teacher = $this->userWithRole($school, 'teacher');

        $this->actingAs($teacher)
            ->post(route('settings.email.update'), [
                'slug' => 'attendance_absence',
                'name' => 'Guardian absence email',
                'subject' => 'Absence notice for {student_name}',
                'body' => 'Dear {guardian_name}, {student_name} was absent on {date}.',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('settings.email.update'), [
                'slug' => 'attendance_absence',
                'name' => 'Guardian absence email',
                'subject' => 'Absence notice for {student_name}',
                'body' => 'Dear {guardian_name}, {student_name} was absent on {date}.',
                'is_active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('notification_templates', [
            'school_id' => $school->id,
            'slug' => 'attendance_absence',
            'channel' => 'email',
            'name' => 'Guardian absence email',
            'subject' => 'Absence notice for {student_name}',
            'is_active' => 1,
        ]);
        $this->assertTrue(AuditLog::query()->where('action', 'settings.email_template_updated')->exists());

        $this->actingAs($admin)
            ->post(route('settings.email.update'), [
                'slug' => 'attendance_absence',
                'name' => 'Missing subject',
                'body' => 'Body only',
            ])
            ->assertSessionHasErrors('subject');

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Email delivery')
            ->assertSee('Not ready')
            ->assertSee('The mail transport is not configured for delivery');

        $this->actingAs($admin)
            ->post(route('settings.email.test'), ['to_email' => 'not-an-email'])
            ->assertSessionHasErrors('to_email');

        $this->actingAs($admin)
            ->post(route('settings.email.test'), ['to_email' => 'parent@example.test'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $log = EmailLog::query()->where('to_email', 'parent@example.test')->firstOrFail();
        $this->assertSame($school->id, $log->school_id);
        $this->assertSame(EmailLog::STATUS_UNCONFIGURED, $log->status);
        $this->assertStringContainsString('not configured for delivery', (string) $log->error);
        $this->assertNotSame(EmailLog::STATUS_SENT, $log->status);
        $this->assertTrue(AuditLog::query()->where('action', 'settings.email_test_queued')->exists());

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('parent@example.test')
            ->assertSee('unconfigured');

        // Another school does not see this school's template or log.
        $otherSchool = School::factory()->create();
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');
        $this->actingAs($otherAdmin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertDontSee('parent@example.test')
            ->assertDontSee('Guardian absence email');

        // A provisioned school gets default SMS and email templates for the same slug.
        $provisioned = app(SchoolProvisioner::class)->register([
            'name' => 'New Provisioned Academy',
            'code' => 'NPA',
            'email' => 'info@npa.example.test',
            'region' => 'Addis Ababa',
            'city' => 'Addis Ababa',
            'address' => 'Bole',
            'admin_name' => 'Provisioned Admin',
            'admin_email' => 'admin@npa.example.test',
        ])['school'];

        $this->assertTrue(NotificationTemplate::query()
            ->where('school_id', $provisioned->id)
            ->where('slug', 'attendance_absence')
            ->where('channel', 'email')
            ->where('is_active', true)
            ->whereNotNull('subject')
            ->exists());
    }

    public function test_email_notifier_queues_templates_sends_when_configured_and_retries_failures(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.test',
            'mail.mailers.smtp.port' => 2525,
            'mail.mailers.smtp.username' => null,
            'mail.mailers.smtp.password' => null,
            'mail.from.address' => 'school@example.test',
        ]);

        Mail::fake();

        $school = School::factory()->create(['name' => 'Green Valley Secondary']);

        NotificationTemplate::query()->create([
            'school_id' => $school->id,
            'slug' => 'attendance_absence',
            'channel' => 'email',
            'name' => 'Absence alert email',
            'subject' => 'Absence notice for {student_name}',
            'body' => 'Dear {guardian_name}, {student_name} was absent on {date}.',
            'is_active' => true,
        ]);

        $notifier = app(EmailNotifier::class);

        $this->assertNull($notifier->queueTemplate($school, 'missing_template', 'parent@example.test'));

        $log = $notifier->queueTemplate($school, 'attendance_absence', 'parent@example.test', [
            'guardian_name' => 'Ms. Ada',
            'student_name' => 'Liya Bekele',
            'date' => '16 Dec 2026',
        ]);

        $this->assertNotNull($log);
        $this->assertSame(EmailLog::STATUS_SENT, $log->fresh()->status);
        $this->assertNull($log->fresh()->error);

        Mail::assertSent(SchoolNotificationMail::class, function (SchoolNotificationMail $mail) {
            return $mail->hasTo('parent@example.test')
                && $mail->mailSubject === 'Absence notice for Liya Bekele'
                && $mail->schoolName === 'Green Valley Secondary'
                && $mail->mailBody === 'Dear Ms. Ada, Liya Bekele was absent on 16 Dec 2026.';
        });

        // Inactive templates are not queued.
        NotificationTemplate::query()
            ->where('school_id', $school->id)
            ->where('channel', 'email')
            ->update(['is_active' => false]);

        $this->assertNull($notifier->queueTemplate($school, 'attendance_absence', 'parent@example.test'));

        // Transport readiness diagnostics are explicit.
        config(['mail.default' => 'log']);
        $manager = app(EmailManager::class);
        $this->assertFalse($manager->configured());
        $this->assertStringContainsString('not configured for delivery', (string) $manager->unconfiguredReason());

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '']);
        $this->assertStringContainsString('SMTP host is not configured', (string) $manager->unconfiguredReason());

        config(['mail.mailers.smtp.host' => 'smtp.example.test', 'mail.mailers.smtp.username' => 'user', 'mail.mailers.smtp.password' => '']);
        $this->assertStringContainsString('MAIL_PASSWORD is empty', (string) $manager->unconfiguredReason());

        // A failing transport retries three times and ends failed, never sent.
        config(['mail.mailers.smtp.password' => 'secret']);
        $failing = Mockery::mock(EmailManager::class);
        $failing->shouldReceive('unconfiguredReason')->andReturn(null);
        $failing->shouldReceive('send')->times(3)->andThrow(new RuntimeException('SMTP connection refused'));
        $this->app->instance(EmailManager::class, $failing);

        $failedLog = $notifier->queue($school, 'retry@example.test', 'Retry test', 'Body');

        $failedLog->refresh();
        $this->assertSame(EmailLog::STATUS_FAILED, $failedLog->status);
        $this->assertSame('SMTP connection refused', $failedLog->error);
    }
}
