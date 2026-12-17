<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\NotificationOutbox;
use App\Models\School;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsTestMessageTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function liveGenericIntegration(School $school): Integration
    {
        return Integration::query()->create([
            'school_id' => $school->id,
            'type' => 'sms',
            'provider' => 'generic_http',
            'is_enabled' => true,
            'mode' => 'live',
            'config' => [
                'endpoint' => 'https://sms.example.test/send',
                'method' => 'POST',
                'api_key' => 'test-secret',
                'auth_header' => 'Authorization',
                'auth_scheme' => 'Bearer',
                'message_id_path' => 'data.id',
            ],
        ]);
    }

    public function test_sms_test_action_requires_permission_validates_phone_and_reports_pending_configuration(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Sms Test Academy']);
        $admin = $this->userWithRole($school, 'school_admin');
        $teacher = $this->userWithRole($school, 'teacher');

        $this->actingAs($teacher)
            ->post(route('settings.sms.test'), ['to_phone' => '+251911234567'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('settings.sms.test'), ['to_phone' => 'not-a-phone'])
            ->assertSessionHasErrors('to_phone');
        $this->assertDatabaseCount('notification_outbox', 0);
        $this->assertDatabaseCount('sms_logs', 0);

        $this->actingAs($admin)
            ->post(route('settings.sms.test'), ['to_phone' => '+251911234567'])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $outbox = NotificationOutbox::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('sms.test', $outbox->event_type);
        $this->assertSame('pending_configuration', $outbox->status);
        $this->assertSame($school->id, $outbox->school_id);
        $this->assertSame('+251911234567', $outbox->recipient_phone);
        $this->assertNull($outbox->provider_message_id);
        $this->assertStringContainsString($school->name, $outbox->body);

        $this->assertDatabaseHas('sms_logs', [
            'notification_outbox_id' => $outbox->id,
            'school_id' => $school->id,
            'provider' => 'none',
            'status' => 'pending_configuration',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'settings.sms_test_queued',
            'school_id' => $school->id,
        ]);
        $this->assertDatabaseMissing('notification_outbox', ['status' => 'delivered']);
        $this->assertDatabaseMissing('sms_logs', ['status' => 'delivered']);

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Send test SMS to')
            ->assertSee('+251911234567');
    }

    public function test_live_generic_gateway_acceptance_is_recorded_honestly_and_scoped_to_the_school(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Alpha Academy']);
        $otherSchool = School::factory()->create(['name' => 'Beta Academy']);
        $admin = $this->userWithRole($school, 'school_admin');

        $this->liveGenericIntegration($otherSchool);

        // Another school's live integration must not be used for this school.
        $this->actingAs($admin)
            ->post(route('settings.sms.test'), ['to_phone' => '+251911234567'])
            ->assertRedirect()
            ->assertSessionHas('warning');

        Http::assertNothingSent();

        $first = NotificationOutbox::withoutGlobalScopes()->orderBy('id')->firstOrFail();
        $this->assertSame('pending_configuration', $first->status);

        $this->liveGenericIntegration($school);

        Http::fake([
            'sms.example.test/*' => Http::response(['data' => ['id' => 'MSG-77']], 200),
        ]);

        $this->actingAs($admin)
            ->post(route('settings.sms.test'), [
                'to_phone' => '+251911234567',
                'message' => 'Custom test body',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $accepted = NotificationOutbox::withoutGlobalScopes()->orderByDesc('id')->firstOrFail();
        $this->assertSame('accepted', $accepted->status);
        $this->assertSame('generic_http', $accepted->provider);
        $this->assertSame('MSG-77', $accepted->provider_message_id);
        $this->assertNotNull($accepted->submitted_at);
        $this->assertNull($accepted->delivered_at);
        $this->assertSame('Custom test body', $accepted->body);

        $this->assertDatabaseHas('sms_logs', [
            'notification_outbox_id' => $accepted->id,
            'school_id' => $school->id,
            'provider' => 'generic_http',
            'status' => 'accepted',
            'http_status' => 200,
        ]);
        $this->assertDatabaseMissing('notification_outbox', ['status' => 'delivered']);
        $this->assertDatabaseMissing('sms_logs', ['status' => 'delivered']);

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://sms.example.test/send'
            && $request['to'] === '+251911234567'
            && $request['message'] === 'Custom test body'
            && $request->hasHeader('Authorization', 'Bearer test-secret'));
    }

    public function test_gateway_failure_is_reported_as_failed_without_retrying_a_test_message(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Failure Academy']);
        $admin = $this->userWithRole($school, 'school_admin');
        $this->liveGenericIntegration($school);

        Http::fake([
            'sms.example.test/*' => Http::response('gateway down', 503),
        ]);

        $this->actingAs($admin)
            ->post(route('settings.sms.test'), ['to_phone' => '+251911234567'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $outbox = NotificationOutbox::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('failed', $outbox->status);
        $this->assertSame(1, $outbox->attempts);
        $this->assertSame(1, $outbox->max_attempts);
        $this->assertStringContainsString('HTTP 503', (string) $outbox->last_error);

        $this->assertDatabaseHas('sms_logs', [
            'notification_outbox_id' => $outbox->id,
            'school_id' => $school->id,
            'provider' => 'generic_http',
            'status' => 'failed',
            'http_status' => 503,
        ]);
        $this->assertDatabaseMissing('notification_outbox', ['status' => 'delivered']);
    }
}
