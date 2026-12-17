<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\NotificationOutbox;
use App\Models\School;
use App\Models\SmsLog;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsSandboxWebhookTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function sandboxSmsIntegration(School $school, string $secret = 'test-sms-webhook-secret', array $overrides = []): Integration
    {
        return Integration::query()->create(array_merge([
            'school_id' => $school->id,
            'type' => 'sms',
            'provider' => 'generic_http',
            'is_enabled' => true,
            'mode' => 'sandbox',
            'config' => [
                'webhook_secret' => $secret,
                'sender_id' => 'IEMS-SANDBOX',
            ],
        ], $overrides));
    }

    protected function sandboxOutbox(School $school, string $messageId = 'SBX-MSG-1', string $status = NotificationOutbox::STATUS_SANDBOX_ACCEPTED): NotificationOutbox
    {
        return NotificationOutbox::withoutGlobalScopes()->create([
            'school_id' => $school->id,
            'event_type' => 'sms.test',
            'idempotency_key' => 'test:'.$messageId.':'.uniqid(),
            'channel' => 'sms',
            'recipient_name' => 'Guardian',
            'recipient_phone' => '+251911234567',
            'body' => 'Attendance alert test body',
            'status' => $status,
            'provider' => 'sandbox:generic_http',
            'provider_message_id' => $messageId,
            'attempts' => 1,
            'max_attempts' => 1,
            'available_at' => now(),
            'submitted_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function signedSmsCallback(string $rawBody, string $secret, ?string $signatureOverride = null): array
    {
        $signature = $signatureOverride ?? 'sha256='.hash_hmac('sha256', $rawBody, $secret);

        return ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_IEMS_SIGNATURE' => $signature];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function smsPayload(NotificationOutbox $outbox, string $status = 'delivered'): string
    {
        return json_encode([
            'message_id' => $outbox->provider_message_id,
            'status' => $status,
            'phone' => $outbox->recipient_phone,
            'school_id' => $outbox->school_id,
        ], JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    public function test_settings_saves_sandbox_mode_and_rejects_unknown_modes(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'ict_admin');

        $this->actingAs($admin)
            ->post(route('settings.integration.update'), [
                'type' => 'sms',
                'provider' => 'generic_http',
                'mode' => 'sandbox',
                'is_enabled' => '1',
                'webhook_secret' => 'sandbox-secret-123',
                'sender_id' => 'IEMS-SBX',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $integration = Integration::query()->firstOrFail();
        $this->assertSame('sandbox', $integration->mode);
        $this->assertTrue($integration->is_enabled);
        $this->assertSame('sandbox-secret-123', $integration->config['webhook_secret']);

        $this->actingAs($admin)
            ->from(route('settings.index'))
            ->post(route('settings.integration.update'), [
                'type' => 'sms',
                'provider' => 'generic_http',
                'mode' => 'production-typo',
                'is_enabled' => '1',
            ])
            ->assertSessionHasErrors('mode');

        $this->assertSame('sandbox', $integration->fresh()->mode);
    }

    public function test_sandbox_test_sms_is_recorded_as_sandbox_accepted_without_sending_anything(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Sandbox SMS Academy']);
        $admin = $this->userWithRole($school, 'school_admin');
        $this->sandboxSmsIntegration($school);

        $this->actingAs($admin)
            ->post(route('settings.sms.test'), [
                'to_phone' => '+251911234567',
                'message' => 'Sandbox test body',
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        Http::assertNothingSent();

        $outbox = NotificationOutbox::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('sandbox_accepted', $outbox->status);
        $this->assertSame('sandbox:generic_http', $outbox->provider);
        $this->assertStringStartsWith('SBX-', (string) $outbox->provider_message_id);
        $this->assertNotNull($outbox->submitted_at);
        $this->assertNull($outbox->delivered_at);

        $this->assertDatabaseHas('sms_logs', [
            'notification_outbox_id' => $outbox->id,
            'school_id' => $school->id,
            'provider' => 'sandbox:generic_http',
            'status' => 'sandbox_accepted',
            'direction' => 'outbound',
        ]);
        $this->assertDatabaseMissing('notification_outbox', ['status' => 'delivered']);

        $this->actingAs($admin)
            ->get(route('sms.index'))
            ->assertOk()
            ->assertSee('Sandbox accepted')
            ->assertSee('sandbox_accepted');

        $this->actingAs($admin)
            ->get(route('sms.show', $outbox))
            ->assertOk()
            ->assertSee('Sandbox test body');

        $this->actingAs($admin)
            ->post(route('sms.retry', $outbox))
            ->assertSessionHas('error');
    }

    public function test_sandbox_mode_without_webhook_secret_is_not_ready_and_never_pretends_to_send(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        Integration::query()->create([
            'school_id' => $school->id,
            'type' => 'sms',
            'provider' => 'generic_http',
            'is_enabled' => true,
            'mode' => 'sandbox',
            'config' => [],
        ]);

        $this->actingAs($admin)
            ->post(route('settings.sms.test'), ['to_phone' => '+251911234567'])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $outbox = NotificationOutbox::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('pending_configuration', $outbox->status);
        $this->assertStringContainsString('webhook secret', (string) $outbox->last_error);
        Http::assertNothingSent();
    }

    public function test_signed_delivery_callback_marks_sandbox_message_delivered_and_is_idempotent(): void
    {
        $school = School::factory()->create();
        $outbox = $this->sandboxOutbox($school);
        $secret = 'test-sms-webhook-secret';
        $this->sandboxSmsIntegration($school, $secret);

        $raw = $this->smsPayload($outbox, 'delivered');

        $this->call('POST', '/sms/callback/sandbox:generic_http', [], [], [], $this->signedSmsCallback($raw, $secret), $raw)
            ->assertOk()
            ->assertJsonPath('data.applied', true)
            ->assertJsonPath('data.status', 'delivered');

        $outbox->refresh();
        $this->assertSame('delivered', $outbox->status);
        $this->assertNotNull($outbox->delivered_at);

        $this->assertDatabaseHas('sms_logs', [
            'notification_outbox_id' => $outbox->id,
            'school_id' => $school->id,
            'provider' => 'sandbox:generic_http',
            'direction' => 'inbound',
            'status' => 'delivered',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sms.delivery_confirmed',
            'school_id' => $school->id,
            'model_id' => $outbox->id,
        ]);

        // Repeated delivery receipt is logged and makes no further change.
        $this->call('POST', '/sms/callback/sandbox:generic_http', [], [], [], $this->signedSmsCallback($raw, $secret), $raw)
            ->assertOk()
            ->assertJsonPath('data.applied', false)
            ->assertJsonPath('data.status', 'delivered');

        $this->assertDatabaseHas('sms_logs', [
            'notification_outbox_id' => $outbox->id,
            'direction' => 'inbound',
            'status' => 'duplicate',
        ]);

        // A late failed receipt never regresses a delivered message.
        $lateFailed = $this->smsPayload($outbox, 'failed');
        $this->call('POST', '/sms/callback/sandbox:generic_http', [], [], [], $this->signedSmsCallback($lateFailed, $secret), $lateFailed)
            ->assertOk()
            ->assertJsonPath('data.applied', false)
            ->assertJsonPath('data.status', 'delivered');

        $this->assertSame('delivered', $outbox->fresh()->status);
        $this->assertDatabaseHas('sms_logs', [
            'notification_outbox_id' => $outbox->id,
            'direction' => 'inbound',
            'status' => 'ignored',
        ]);
        $this->assertSame(1, SmsLog::query()->where('notification_outbox_id', $outbox->id)->where('direction', 'inbound')->where('status', 'delivered')->count());
    }

    public function test_failed_callback_for_accepted_message_is_logged_but_not_applied(): void
    {
        $school = School::factory()->create();
        $outbox = $this->sandboxOutbox($school, 'SBX-MSG-FAIL');
        $secret = 'test-sms-webhook-secret';
        $this->sandboxSmsIntegration($school, $secret);

        $raw = $this->smsPayload($outbox, 'failed');

        $this->call('POST', '/sms/callback/sandbox:generic_http', [], [], [], $this->signedSmsCallback($raw, $secret), $raw)
            ->assertOk()
            ->assertJsonPath('data.applied', false)
            ->assertJsonPath('data.status', 'sandbox_accepted');

        $outbox->refresh();
        $this->assertSame('sandbox_accepted', $outbox->status);
        $this->assertNull($outbox->delivered_at);

        $log = SmsLog::query()->where('notification_outbox_id', $outbox->id)->where('direction', 'inbound')->firstOrFail();
        $this->assertSame('ignored', $log->status);
        $this->assertStringContainsString('not changed automatically', (string) $log->error);
    }

    public function test_invalid_signature_missing_message_and_unknown_provider_are_rejected_and_logged(): void
    {
        $school = School::factory()->create();
        $outbox = $this->sandboxOutbox($school, 'SBX-MSG-SIG');
        $secret = 'test-sms-webhook-secret';
        $this->sandboxSmsIntegration($school, $secret);

        $raw = $this->smsPayload($outbox, 'delivered');

        $this->call('POST', '/sms/callback/sandbox:generic_http', [], [], [], $this->signedSmsCallback($raw, $secret, 'sha256=deadbeef'), $raw)
            ->assertStatus(400);

        $this->assertSame('sandbox_accepted', $outbox->fresh()->status);
        $this->assertDatabaseHas('sms_logs', [
            'notification_outbox_id' => null,
            'school_id' => $school->id,
            'direction' => 'inbound',
            'status' => 'invalid_signature',
        ]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'sms.delivery_confirmed']);

        $this->call('POST', '/sms/callback/sandbox:generic_http', [], [], [], ['CONTENT_TYPE' => 'application/json'], $raw)
            ->assertStatus(400);

        $unknownPayload = json_encode([
            'message_id' => 'SBX-NOT-FOUND',
            'status' => 'delivered',
            'school_id' => $school->id,
        ], JSON_UNESCAPED_SLASHES) ?: '{}';

        $this->call('POST', '/sms/callback/sandbox:generic_http', [], [], [], $this->signedSmsCallback($unknownPayload, $secret), $unknownPayload)
            ->assertNotFound();

        $this->assertDatabaseHas('sms_logs', [
            'school_id' => $school->id,
            'direction' => 'inbound',
            'status' => 'unmatched',
        ]);

        $this->call('POST', '/sms/callback/unknown_provider', [], [], [], ['CONTENT_TYPE' => 'application/json'], $raw)
            ->assertNotFound();

        $this->assertDatabaseHas('sms_logs', [
            'provider' => 'unknown_provider',
            'direction' => 'inbound',
            'status' => 'rejected',
        ]);
    }

    public function test_live_integration_delivery_callback_with_matching_secret_marks_message_delivered(): void
    {
        $school = School::factory()->create();
        $outbox = NotificationOutbox::withoutGlobalScopes()->create([
            'school_id' => $school->id,
            'event_type' => 'attendance_absence',
            'idempotency_key' => 'live:1',
            'channel' => 'sms',
            'recipient_phone' => '+251911234567',
            'body' => 'Absence alert',
            'status' => NotificationOutbox::STATUS_ACCEPTED,
            'provider' => 'generic_http',
            'provider_message_id' => 'GW-MSG-1',
            'attempts' => 1,
            'max_attempts' => 3,
            'submitted_at' => now(),
        ]);

        $secret = 'live-callback-secret';

        Integration::query()->create([
            'school_id' => $school->id,
            'type' => 'sms',
            'provider' => 'generic_http',
            'is_enabled' => true,
            'mode' => 'live',
            'config' => [
                'endpoint' => 'https://sms.example.test/send',
                'webhook_secret' => $secret,
            ],
        ]);

        $raw = json_encode([
            'message_id' => 'GW-MSG-1',
            'status' => 'delivered',
            'school_id' => $school->id,
        ], JSON_UNESCAPED_SLASHES) ?: '{}';

        $this->call('POST', '/sms/callback/generic_http', [], [], [], $this->signedSmsCallback($raw, $secret), $raw)
            ->assertOk()
            ->assertJsonPath('data.applied', true);

        $outbox->refresh();
        $this->assertSame('delivered', $outbox->status);
        $this->assertNotNull($outbox->delivered_at);
    }

    public function test_sandbox_commands_configure_simulate_delivery_and_fixture(): void
    {
        $school = School::factory()->create(['code' => 'SBXCMD', 'name' => 'Sandbox Command School']);

        $this->artisan('sandbox:configure', ['--school' => 'SBXCMD', '--type' => 'sms'])
            ->assertSuccessful();

        $integration = Integration::query()->where('type', 'sms')->firstOrFail();
        $this->assertSame('sandbox', $integration->mode);
        $this->assertNotEmpty($integration->config['webhook_secret']);

        $outbox = $this->sandboxOutbox($school, 'SBX-CMD-1');

        $this->artisan('sms:simulate-delivery', ['--school' => 'SBXCMD', '--outbox' => $outbox->id])
            ->expectsOutputToContain('HTTP 200')
            ->assertSuccessful();

        $this->assertSame('delivered', $outbox->fresh()->status);

        $second = $this->sandboxOutbox($school, 'SBX-CMD-2');

        $this->artisan('sms:simulate-delivery', [
            '--school' => 'SBXCMD',
            '--outbox' => $second->id,
            '--status' => 'failed',
        ])->assertSuccessful();

        $this->assertSame('sandbox_accepted', $second->fresh()->status);

        $third = $this->sandboxOutbox($school, 'SBX-CMD-3');

        $this->artisan('sms:simulate-delivery', [
            '--school' => 'SBXCMD',
            '--outbox' => $third->id,
            '--bad-signature' => true,
        ])->expectsOutputToContain('HTTP 400')->assertFailed();

        $this->assertSame('sandbox_accepted', $third->fresh()->status);

        $fourth = $this->sandboxOutbox($school, 'SBX-CMD-4');

        $this->artisan('sms:simulate-delivery', [
            '--school' => 'SBXCMD',
            '--outbox' => $fourth->id,
            '--fixture' => 'sms-delivery-callback.json',
        ])->assertSuccessful();

        $this->assertSame('delivered', $fourth->fresh()->status);
    }

    public function test_sandbox_bulk_simulation_uses_bulk_contract_and_refuses_when_live_integration_exists(): void
    {
        $school = School::factory()->create(['code' => 'BULKSBX', 'name' => 'Bulk Sandbox School']);

        $this->artisan('sandbox:configure', ['--school' => 'BULKSBX', '--type' => 'sms'])
            ->assertSuccessful();

        $this->artisan('sms:simulate-bulk', ['--school' => 'BULKSBX', '--count' => 3])
            ->assertSuccessful();

        $batch = NotificationOutbox::withoutGlobalScopes()->where('event_type', 'sms.sandbox_bulk')->get();
        $this->assertCount(3, $batch);
        $this->assertTrue($batch->every(fn (NotificationOutbox $message) => $message->status === 'sandbox_accepted'
            && $message->provider === 'sandbox:generic_http'
            && str_starts_with((string) $message->provider_message_id, 'SBX-')));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sms.sandbox_bulk_simulated',
            'school_id' => $school->id,
        ]);
        $this->assertSame(3, SmsLog::query()->where('provider', 'sandbox:generic_http')->where('status', 'sandbox_accepted')->count());

        Integration::query()->create([
            'school_id' => $school->id,
            'type' => 'sms',
            'provider' => 'afromessage',
            'is_enabled' => true,
            'mode' => 'live',
            'config' => ['api_key' => 'live-key'],
        ]);

        $this->artisan('sms:simulate-bulk', ['--school' => 'BULKSBX', '--count' => 2])
            ->expectsOutputToContain('Refusing sandbox bulk simulation')
            ->assertFailed();

        $this->assertSame(3, NotificationOutbox::withoutGlobalScopes()->where('event_type', 'sms.sandbox_bulk')->count());
    }
}
