<?php

namespace Tests\Feature;

use App\Jobs\SendSmsCampaignJob;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\Integration;
use App\Models\NotificationOutbox;
use App\Models\School;
use App\Models\Section;
use App\Models\SmsCampaign;
use App\Models\SmsLog;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\Sms\SmsCampaignLimits;
use App\Services\Sms\SmsSegmentCalculator;
use App\Services\StudentNumberGenerator;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SmsCampaignTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function sandboxSmsIntegration(School $school, string $secret = 'test-sms-webhook-secret'): Integration
    {
        return Integration::query()->create([
            'school_id' => $school->id,
            'type' => 'sms',
            'provider' => 'generic_http',
            'is_enabled' => true,
            'mode' => 'sandbox',
            'config' => [
                'webhook_secret' => $secret,
                'sender_id' => 'IEMS-SANDBOX',
            ],
        ]);
    }

    protected function attachGuardian(
        Student $student,
        string $name,
        ?string $phone,
        bool $primary = true,
        bool $verified = false,
    ): Guardian {
        $guardian = Guardian::factory()->create([
            'full_name' => $name,
            'phone' => $phone ?? '',
            'alt_phone' => null,
            'phone_verified_at' => $verified ? now() : null,
        ]);

        $student->guardians()->attach($guardian->id, [
            'relationship' => 'parent',
            'is_primary' => $primary,
        ]);

        return $guardian;
    }

    protected function makeStaff(School $school, array $attributes = []): Staff
    {
        return Staff::query()->create(array_merge([
            'school_id' => $school->id,
            'employee_no' => 'STF-'.fake()->unique()->numerify('####'),
            'first_name' => 'Staff',
            'last_name' => 'Member',
            'position' => 'Accountant',
            'employment_type' => 'full_time',
            'status' => 'active',
            'phone' => '+251922000001',
        ], $attributes));
    }

    protected function signedCallback(string $rawBody, string $secret): array
    {
        return [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_IEMS_SIGNATURE' => 'sha256='.hash_hmac('sha256', $rawBody, $secret),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    protected function updateCampaignSettings(School $school, array $settings): void
    {
        $school->refresh();
        $school->update([
            'settings' => array_merge($school->settings ?? [], $settings),
        ]);
    }

    public function test_composer_and_preview_resolve_parent_filters_dedupe_and_exclude_other_schools(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Alpha Academy']);
        $otherSchool = School::factory()->create(['name' => 'Beta Academy']);
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);

        $gradeTen = GradeLevel::factory()->grade(10)->create(['school_id' => $school->id]);
        $sectionB = Section::factory()->forGrade($gradeTen)->create();

        $studentOne = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->attachGuardian($studentOne, 'Abebe Primary', '+251911000001', true, true);
        $this->attachGuardian($studentOne, 'Abebe Secondary', '+251911000099', false, false);

        $studentTwo = $this->enrolledStudent($school, $structure['year'], $gradeTen, $sectionB);
        $this->attachGuardian($studentTwo, 'Dedupe Parent One', '+251911000002', true, false);

        $studentThree = $this->enrolledStudent($school, $structure['year'], $gradeTen, $sectionB);
        $this->attachGuardian($studentThree, 'Dedupe Parent Two', '+251911000002', true, false);

        $studentFour = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->attachGuardian($studentFour, 'Missing Phone Parent', null, true, false);

        $otherStructure = $this->academicSetup($otherSchool);
        $otherStudent = $this->enrolledStudent($otherSchool, $otherStructure['year'], $otherStructure['grade'], $otherStructure['section']);
        $this->attachGuardian($otherStudent, 'Other School Parent', '+251911999999', true, true);

        $this->actingAs($admin)
            ->get(route('sms.campaigns.index'))
            ->assertOk()
            ->assertSee('Campaign history');

        $this->actingAs($admin)
            ->get(route('sms.campaigns.create'))
            ->assertOk()
            ->assertSee('Recipient preview')
            ->assertSee('New SMS campaign');

        // Grade 9 primary guardians: only Abebe Primary is reachable; the missing phone is counted, not sent.
        $filtered = $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'parents',
            'grade_level_id' => $structure['grade']->id,
        ]))->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('missing_phone', 1)
            ->assertJsonPath('duplicates_skipped', 0);

        $this->assertSame('Abebe Primary', $filtered->json('recipients.0.name'));
        $this->assertSame('+251911000001', $filtered->json('recipients.0.phone'));
        $this->assertStringContainsString($studentOne->fullName(), $filtered->json('recipients.0.context'));
        $this->assertStringNotContainsString('Other School Parent', $filtered->getContent());

        // All linked guardians includes the unverified secondary contact.
        $allGuardians = $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'parents',
            'grade_level_id' => $structure['grade']->id,
            'guardian_scope' => 'all',
        ]))->assertOk()->assertJsonPath('total', 2);

        $this->assertContains('Abebe Secondary', collect($allGuardians->json('recipients'))->pluck('name')->all());

        // Verified-only filter drops unverified primary guardians.
        $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'parents',
            'grade_level_id' => $structure['grade']->id,
            'verified_only' => '1',
        ]))->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('recipients.0.name', 'Abebe Primary');

        // Grade 10 contains two primary guardians sharing one phone: only one message would be queued.
        $deduped = $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'parents',
            'grade_level_id' => $gradeTen->id,
        ]))->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('duplicates_skipped', 1);

        $this->assertSame('+251911000002', $deduped->json('recipients.0.phone'));

        // Message analysis is included when a message is supplied.
        $analysis = $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'parents',
            'grade_level_id' => $structure['grade']->id,
            'message' => str_repeat('a', 161),
        ]))->assertOk()
            ->assertJsonPath('analysis.encoding', 'GSM-7')
            ->assertJsonPath('analysis.segments', 2);

        $this->assertSame(161, $analysis->json('analysis.characters'));
    }

    public function test_preview_resolves_teacher_staff_and_student_portal_audiences(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);

        $activeTeacher = Teacher::factory()->forSchool($school)->create([
            'phone' => '+251933000001',
            'status' => 'active',
            'first_name' => 'Active',
            'middle_name' => null,
            'last_name' => 'Teacher',
        ]);
        Teacher::factory()->forSchool($school)->create([
            'phone' => '+251933000002',
            'status' => 'inactive',
            'first_name' => 'Inactive',
            'middle_name' => null,
            'last_name' => 'Teacher',
        ]);

        $this->makeStaff($school, [
            'first_name' => 'Active',
            'last_name' => 'Staff',
            'phone' => '+251944000001',
            'status' => 'active',
        ]);
        $this->makeStaff($school, [
            'first_name' => 'Former',
            'last_name' => 'Staff',
            'phone' => '+251944000002',
            'status' => 'inactive',
        ]);

        $studentWithAccount = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section'], [
            'first_name' => 'Portal',
            'middle_name' => null,
            'last_name' => 'Student',
        ]);
        $portalUser = $this->userWithRole($school, 'student', ['phone' => '+251955000001']);
        $studentWithAccount->update(['user_id' => $portalUser->id]);
        $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);

        $teachersActive = $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'teachers',
            'staff_status' => 'active',
        ]))->assertOk()->assertJsonPath('total', 1);

        $this->assertSame('Active Teacher', $teachersActive->json('recipients.0.name'));
        $this->assertSame($activeTeacher->phone, $teachersActive->json('recipients.0.phone'));

        $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'teachers',
            'staff_status' => 'all',
        ]))->assertOk()->assertJsonPath('total', 2);

        $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'staff',
            'staff_status' => 'active',
        ]))->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('recipients.0.name', 'Active Staff');

        $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'students',
            'grade_level_id' => $structure['grade']->id,
        ]))->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('recipients.0.name', 'Portal Student')
            ->assertJsonPath('recipients.0.phone', '+251955000001');
    }

    public function test_preview_validates_cross_tenant_filters_and_mismatched_section(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $otherStructure = $this->academicSetup($otherSchool);

        $gradeTen = GradeLevel::factory()->grade(10)->create(['school_id' => $school->id]);
        $sectionB = Section::factory()->forGrade($gradeTen)->create();

        $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'parents',
            'grade_level_id' => $otherStructure['grade']->id,
        ]))->assertStatus(422)->assertJsonValidationErrors('grade_level_id');

        $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'parents',
            'section_id' => $otherStructure['section']->id,
        ]))->assertStatus(422)->assertJsonValidationErrors('section_id');

        $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'parents',
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $sectionB->id,
        ]))->assertStatus(422)->assertJsonValidationErrors('section_id');

        $this->actingAs($admin)->getJson(route('sms.campaigns.preview', [
            'audience' => 'everyone',
        ]))->assertStatus(422)->assertJsonValidationErrors('audience');
    }

    public function test_campaign_permissions_require_sms_campaigns_capability(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $teacher = $this->userWithRole($school, 'teacher');
        $vicePrincipal = $this->userWithRole($school, 'vice_principal');

        $this->actingAs($teacher)->get(route('sms.campaigns.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('sms.campaigns.create'))->assertForbidden();
        $this->actingAs($teacher)->post(route('sms.campaigns.store'), [])->assertForbidden();

        // Vice principals can view SMS history but cannot compose or dispatch campaigns.
        $this->actingAs($vicePrincipal)->get(route('sms.campaigns.index'))->assertOk();
        $this->actingAs($vicePrincipal)->get(route('sms.campaigns.create'))->assertForbidden();
        $this->actingAs($vicePrincipal)->getJson(route('sms.campaigns.preview', ['audience' => 'parents']))->assertForbidden();
    }

    public function test_draft_campaign_saves_without_queueing_and_can_be_deleted(): void
    {
        $this->seedAccessControl();
        Queue::fake();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $guardian = $this->attachGuardian($student, 'Draft Guardian', '+251911111111', true, true);

        $response = $this->actingAs($admin)->post(route('sms.campaigns.store'), [
            'name' => 'Draft meeting reminder',
            'body' => 'Parent meeting on Friday at 10:00.',
            'audience' => 'parents',
            'grade_level_id' => $structure['grade']->id,
            'section_id' => $structure['section']->id,
            'guardian_scope' => 'primary',
            'verified_only' => '1',
            'action' => 'draft',
        ]);

        $campaign = SmsCampaign::withoutGlobalScopes()->latest('id')->firstOrFail();

        $response->assertRedirect(route('sms.campaigns.show', $campaign))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Draft saved'));

        $this->assertSame(SmsCampaign::STATUS_DRAFT, $campaign->status);
        $this->assertSame(1, $campaign->recipient_count);
        $this->assertSame($admin->id, $campaign->created_by);
        $this->assertSame($school->id, $campaign->school_id);
        $this->assertSame($structure['section']->id, $campaign->filters['section_id']);
        $this->assertNull($campaign->dispatched_at);

        $this->assertSame(0, NotificationOutbox::withoutGlobalScopes()->count());
        Queue::assertNotPushed(SendSmsCampaignJob::class);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sms.campaign_drafted',
            'school_id' => $school->id,
            'model_id' => $campaign->id,
        ]);

        $this->actingAs($admin)
            ->get(route('sms.campaigns.show', $campaign))
            ->assertOk()
            ->assertSee('Draft campaign')
            ->assertSee('Draft meeting reminder')
            ->assertSee('No messages have been queued.');

        $this->actingAs($admin)
            ->get(route('sms.campaigns.index'))
            ->assertOk()
            ->assertSee('Draft meeting reminder')
            ->assertSee('Not dispatched');

        $this->actingAs($admin)
            ->delete(route('sms.campaigns.destroy', $campaign))
            ->assertRedirect(route('sms.campaigns.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('sms_campaigns', ['id' => $campaign->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sms.campaign_deleted',
            'school_id' => $school->id,
        ]);
    }

    public function test_sandbox_campaign_dispatch_uses_bulk_contract_and_never_fakes_delivery(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['name' => 'Sandbox Campaign Academy']);
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $secret = 'campaign-webhook-secret';
        $this->sandboxSmsIntegration($school, $secret);
        Http::fake();

        $firstStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $firstGuardian = $this->attachGuardian($firstStudent, 'First Campaign Parent', '+251911222001', true, true);

        $gradeTen = GradeLevel::factory()->grade(10)->create(['school_id' => $school->id]);
        $sectionB = Section::factory()->forGrade($gradeTen)->create();
        $secondStudent = $this->enrolledStudent($school, $structure['year'], $gradeTen, $sectionB);
        $secondGuardian = $this->attachGuardian($secondStudent, 'Second Campaign Parent', '+251911222002', true, false);

        $response = $this->actingAs($admin)->post(route('sms.campaigns.store'), [
            'name' => 'School closure notice',
            'body' => 'School will be closed tomorrow due to maintenance.',
            'audience' => 'parents',
            'guardian_scope' => 'primary',
            'action' => 'send',
        ]);

        $campaign = SmsCampaign::withoutGlobalScopes()->latest('id')->firstOrFail();

        $response->assertRedirect(route('sms.campaigns.show', $campaign))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'processed for 2 recipient(s)'));

        Http::assertNothingSent();

        $campaign->refresh();
        $this->assertSame(SmsCampaign::STATUS_DISPATCHED, $campaign->status);
        $this->assertSame(2, $campaign->recipient_count);
        $this->assertNotNull($campaign->dispatched_at);

        $messages = NotificationOutbox::withoutGlobalScopes()
            ->where('event_type', 'sms.campaign')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $messages);
        $this->assertSame(
            [(string) $firstGuardian->phone, (string) $secondGuardian->phone],
            $messages->pluck('recipient_phone')->sort()->values()->all(),
        );

        foreach ($messages as $message) {
            $this->assertSame($school->id, $message->school_id);
            $this->assertSame(SmsCampaign::class, $message->notifiable_type);
            $this->assertSame($campaign->id, $message->notifiable_id);
            $this->assertSame(NotificationOutbox::STATUS_SANDBOX_ACCEPTED, $message->status);
            $this->assertSame('sandbox:generic_http', $message->provider);
            $this->assertStringStartsWith('SBX-', (string) $message->provider_message_id);
            $this->assertSame(1, $message->attempts);
            $this->assertNotNull($message->submitted_at);
            $this->assertNull($message->delivered_at);
            $this->assertNotEmpty(data_get($message->payload, 'context'));
            $this->assertSame($campaign->id, data_get($message->payload, 'campaign_id'));
        }

        $this->assertSame(2, SmsLog::query()->where('status', 'sandbox_accepted')->where('direction', 'outbound')->count());
        $this->assertDatabaseMissing('notification_outbox', ['status' => 'delivered']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sms.campaign_queued', 'school_id' => $school->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sms.campaign_dispatched', 'school_id' => $school->id]);

        $this->actingAs($admin)
            ->get(route('sms.campaigns.show', $campaign))
            ->assertOk()
            ->assertSee('School closure notice')
            ->assertSee('First Campaign Parent')
            ->assertSee('Second Campaign Parent')
            ->assertSee('Sandbox accepted')
            ->assertSee('+251911222001');

        // Only a valid signed delivery callback may advance a message to delivered.
        $firstMessage = $messages->firstWhere('recipient_phone', $firstGuardian->phone);
        $secondMessage = $messages->firstWhere('recipient_phone', $secondGuardian->phone);
        $raw = json_encode([
            'message_id' => $firstMessage->provider_message_id,
            'status' => 'delivered',
            'phone' => $firstMessage->recipient_phone,
            'school_id' => $school->id,
        ], JSON_UNESCAPED_SLASHES) ?: '{}';

        $this->call('POST', '/sms/callback/sandbox:generic_http', [], [], [], $this->signedCallback($raw, $secret), $raw)
            ->assertOk()
            ->assertJsonPath('data.applied', true);

        $firstMessage->refresh();
        $this->assertSame(NotificationOutbox::STATUS_DELIVERED, $firstMessage->status);
        $this->assertNotNull($firstMessage->delivered_at);
        $this->assertSame(NotificationOutbox::STATUS_SANDBOX_ACCEPTED, $secondMessage->fresh()->status);

        $this->actingAs($admin)
            ->get(route('sms.campaigns.show', ['campaign' => $campaign, 'status' => 'delivered']))
            ->assertOk()
            ->assertSee('First Campaign Parent')
            ->assertDontSee('Second Campaign Parent');
    }

    public function test_campaign_without_provider_records_pending_configuration_and_never_marks_delivered(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->attachGuardian($student, 'Unconfigured Parent', '+251911333001', true, true);

        $response = $this->actingAs($admin)->post(route('sms.campaigns.store'), [
            'name' => 'No gateway campaign',
            'body' => 'This must not pretend to send.',
            'audience' => 'parents',
            'action' => 'send',
        ]);

        $campaign = SmsCampaign::withoutGlobalScopes()->latest('id')->firstOrFail();

        $response->assertRedirect(route('sms.campaigns.show', $campaign))
            ->assertSessionHas('warning', fn (string $message) => str_contains($message, 'no message was accepted'));

        $this->assertSame(SmsCampaign::STATUS_FAILED, $campaign->status);

        $message = NotificationOutbox::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(NotificationOutbox::STATUS_PENDING_CONFIGURATION, $message->status);
        $this->assertNull($message->provider);
        $this->assertNull($message->provider_message_id);
        $this->assertSame(1, $message->attempts);
        $this->assertStringContainsString('No SMS gateway is configured', (string) $message->last_error);
        $this->assertDatabaseMissing('notification_outbox', ['status' => 'delivered']);
        $this->assertDatabaseMissing('sms_logs', ['status' => 'delivered']);
        $this->assertDatabaseHas('sms_logs', [
            'notification_outbox_id' => $message->id,
            'provider' => 'none',
            'status' => 'pending_configuration',
            'direction' => 'outbound',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sms.campaign_dispatched', 'school_id' => $school->id]);

        $this->actingAs($admin)
            ->get(route('sms.campaigns.show', $campaign))
            ->assertOk()
            ->assertSee('Campaign job failed')
            ->assertSee('Pending configuration');
    }

    public function test_saved_draft_can_be_dispatched_later_and_processed_campaign_is_protected(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->attachGuardian($student, 'Draft Dispatch Parent', '+251911444001', true, true);

        $this->actingAs($admin)->post(route('sms.campaigns.store'), [
            'name' => 'Later dispatch',
            'body' => 'Dispatching a saved draft.',
            'audience' => 'parents',
            'action' => 'draft',
        ])->assertRedirect();

        $campaign = SmsCampaign::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(SmsCampaign::STATUS_DRAFT, $campaign->status);
        $this->sandboxSmsIntegration($school);
        Http::fake();

        $this->actingAs($admin)
            ->post(route('sms.campaigns.dispatch', $campaign))
            ->assertRedirect(route('sms.campaigns.show', $campaign))
            ->assertSessionHas('success');

        $campaign->refresh();
        $this->assertSame(SmsCampaign::STATUS_DISPATCHED, $campaign->status);
        $this->assertSame(1, $campaign->messages()->count());
        $this->assertSame(NotificationOutbox::STATUS_SANDBOX_ACCEPTED, $campaign->messages()->firstOrFail()->status);
        Http::assertNothingSent();

        $this->actingAs($admin)
            ->from(route('sms.campaigns.show', $campaign))
            ->post(route('sms.campaigns.dispatch', $campaign))
            ->assertRedirect(route('sms.campaigns.show', $campaign))
            ->assertSessionHasErrors('campaign');

        $this->actingAs($admin)
            ->from(route('sms.campaigns.show', $campaign))
            ->delete(route('sms.campaigns.destroy', $campaign))
            ->assertRedirect(route('sms.campaigns.show', $campaign))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('sms_campaigns', ['id' => $campaign->id, 'status' => SmsCampaign::STATUS_DISPATCHED]);
        $this->assertSame(1, NotificationOutbox::withoutGlobalScopes()->where('event_type', 'sms.campaign')->count());
    }

    public function test_campaigns_are_isolated_between_schools(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $otherAdmin = $this->userWithRole($otherSchool, 'school_admin');

        $campaign = SmsCampaign::factory()->forSchool($school)->create();

        $this->actingAs($otherAdmin)
            ->get(route('sms.campaigns.show', $campaign))
            ->assertNotFound();

        $this->actingAs($otherAdmin)
            ->delete(route('sms.campaigns.destroy', $campaign))
            ->assertNotFound();

        $this->assertDatabaseHas('sms_campaigns', ['id' => $campaign->id]);
    }

    public function test_segment_calculator_counts_gsm7_and_unicode_segments(): void
    {
        $calculator = app(SmsSegmentCalculator::class);

        $single = $calculator->analyze(str_repeat('a', 160));
        $this->assertSame('GSM-7', $single['encoding']);
        $this->assertSame(1, $single['segments']);
        $this->assertSame(0, $single['remaining']);

        $concatenated = $calculator->analyze(str_repeat('a', 161));
        $this->assertSame('GSM-7', $concatenated['encoding']);
        $this->assertSame(2, $concatenated['segments']);
        $this->assertSame(145, $concatenated['remaining']);

        $extended = $calculator->analyze(str_repeat('€', 80));
        $this->assertSame('GSM-7', $extended['encoding']);
        $this->assertSame(80, $extended['characters']);
        $this->assertSame(160, $extended['units']);
        $this->assertSame(1, $extended['segments']);

        $extendedSplit = $calculator->analyze(str_repeat('€', 81));
        $this->assertSame(2, $extendedSplit['segments']);

        $unicode = $calculator->analyze(str_repeat('ሰ', 70));
        $this->assertSame('UCS-2', $unicode['encoding']);
        $this->assertSame(1, $unicode['segments']);

        $unicodeSplit = $calculator->analyze(str_repeat('ሰ', 71));
        $this->assertSame('UCS-2', $unicodeSplit['encoding']);
        $this->assertSame(2, $unicodeSplit['segments']);
        $this->assertSame(67, $unicodeSplit['segment_size']);
    }

    public function test_campaign_can_be_scheduled_and_scheduler_dispatches_it_when_due(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->attachGuardian($student, 'Scheduled Parent', '+251911555001', true, true);
        $this->sandboxSmsIntegration($school);
        Http::fake();

        $scheduledFor = now()->addHour()->startOfMinute();

        $this->actingAs($admin)
            ->post(route('sms.campaigns.store'), [
                'name' => 'Scheduled meeting reminder',
                'body' => 'Reminder: parent meeting tomorrow at 10:00.',
                'audience' => 'parents',
                'guardian_scope' => 'primary',
                'action' => 'schedule',
                'scheduled_at' => $scheduledFor->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $campaign = SmsCampaign::withoutGlobalScopes()->latest('id')->firstOrFail();

        $this->assertSame(SmsCampaign::STATUS_SCHEDULED, $campaign->status);
        $this->assertNotNull($campaign->scheduled_at);
        $this->assertTrue($campaign->scheduled_at->equalTo($scheduledFor));
        $this->assertSame(1, $campaign->recipient_count);
        $this->assertNull($campaign->dispatched_at);
        $this->assertSame(0, NotificationOutbox::withoutGlobalScopes()->count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sms.campaign_scheduled',
            'school_id' => $school->id,
            'model_id' => $campaign->id,
        ]);

        $this->actingAs($admin)
            ->get(route('sms.campaigns.show', $campaign))
            ->assertOk()
            ->assertSee('Scheduled campaign')
            ->assertSee('Planned for')
            ->assertSee('Cancel schedule');

        $this->actingAs($admin)
            ->get(route('sms.campaigns.index'))
            ->assertOk()
            ->assertSee('Scheduled meeting reminder')
            ->assertSee('Scheduled');

        // Before the scheduled time the scheduler leaves the campaign untouched.
        $this->artisan('sms:dispatch-scheduled')
            ->expectsOutput('No scheduled SMS campaigns are due.')
            ->assertSuccessful();

        $this->assertSame(SmsCampaign::STATUS_SCHEDULED, $campaign->fresh()->status);
        $this->assertSame(0, NotificationOutbox::withoutGlobalScopes()->count());

        // Once due, the scheduler queues recipients and runs the existing sandbox job.
        $this->travel(2)->hours();
        $this->artisan('sms:dispatch-scheduled')->assertSuccessful();

        $campaign->refresh();
        $this->assertSame(SmsCampaign::STATUS_DISPATCHED, $campaign->status);
        $this->assertNotNull($campaign->dispatched_at);
        $this->assertSame(1, $campaign->messages()->count());
        $this->assertSame(NotificationOutbox::STATUS_SANDBOX_ACCEPTED, $campaign->messages()->firstOrFail()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sms.campaign_queued',
            'school_id' => $school->id,
            'model_id' => $campaign->id,
        ]);
        Http::assertNothingSent();

        // Scheduling requires a future date and time.
        $this->actingAs($admin)
            ->from(route('sms.campaigns.create'))
            ->post(route('sms.campaigns.store'), [
                'name' => 'Past schedule',
                'body' => 'Should be rejected.',
                'audience' => 'parents',
                'action' => 'schedule',
                'scheduled_at' => now()->subHour()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('scheduled_at');

        $this->actingAs($admin)
            ->from(route('sms.campaigns.create'))
            ->post(route('sms.campaigns.store'), [
                'name' => 'Missing schedule',
                'body' => 'Should be rejected.',
                'audience' => 'parents',
                'action' => 'schedule',
            ])
            ->assertSessionHasErrors('scheduled_at');
    }

    public function test_scheduled_campaign_can_be_dispatched_now_or_cancelled_before_due(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->attachGuardian($student, 'Early Dispatch Parent', '+251911555002', true, true);
        $this->sandboxSmsIntegration($school);
        Http::fake();

        $payload = [
            'name' => 'Scheduled manual dispatch',
            'body' => 'Dispatch this scheduled campaign early.',
            'audience' => 'parents',
            'action' => 'schedule',
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ];

        $this->actingAs($admin)->post(route('sms.campaigns.store'), $payload)->assertRedirect();
        $first = SmsCampaign::withoutGlobalScopes()->latest('id')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('sms.campaigns.dispatch', $first))
            ->assertRedirect(route('sms.campaigns.show', $first))
            ->assertSessionHas('success');

        $first->refresh();
        $this->assertSame(SmsCampaign::STATUS_DISPATCHED, $first->status);
        $this->assertSame(1, $first->messages()->count());
        $this->assertSame(NotificationOutbox::STATUS_SANDBOX_ACCEPTED, $first->messages()->firstOrFail()->status);

        $this->actingAs($admin)->post(route('sms.campaigns.store'), array_merge($payload, [
            'name' => 'Scheduled cancellation',
        ]))->assertRedirect();
        $second = SmsCampaign::withoutGlobalScopes()->latest('id')->firstOrFail();

        $this->actingAs($admin)
            ->delete(route('sms.campaigns.destroy', $second))
            ->assertRedirect(route('sms.campaigns.index'))
            ->assertSessionHas('success', 'Scheduled campaign cancelled.');

        $this->assertDatabaseMissing('sms_campaigns', ['id' => $second->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sms.campaign_deleted',
            'school_id' => $school->id,
            'model_id' => $second->id,
        ]);
    }

    public function test_school_campaign_switch_blocks_queueing_while_drafts_still_save(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $student = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->attachGuardian($student, 'Switch Parent', '+251911555003', true, true);

        $this->updateCampaignSettings($school, ['sms_campaigns_enabled' => false]);

        $this->actingAs($admin)
            ->get(route('sms.campaigns.create'))
            ->assertOk()
            ->assertSee('Bulk SMS campaigns are disabled for this school');

        $this->actingAs($admin)
            ->from(route('sms.campaigns.create'))
            ->post(route('sms.campaigns.store'), [
                'name' => 'Blocked immediate campaign',
                'body' => 'Must not queue.',
                'audience' => 'parents',
                'action' => 'send',
            ])
            ->assertSessionHasErrors('campaign');

        $this->actingAs($admin)
            ->from(route('sms.campaigns.create'))
            ->post(route('sms.campaigns.store'), [
                'name' => 'Blocked scheduled campaign',
                'body' => 'Must not schedule.',
                'audience' => 'parents',
                'action' => 'schedule',
                'scheduled_at' => now()->addHour()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('campaign');

        $this->assertSame(0, SmsCampaign::withoutGlobalScopes()->count());
        $this->assertSame(0, NotificationOutbox::withoutGlobalScopes()->count());

        $this->actingAs($admin)
            ->post(route('sms.campaigns.store'), [
                'name' => 'Draft allowed while disabled',
                'body' => 'Draft can be saved but not dispatched.',
                'audience' => 'parents',
                'action' => 'draft',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $draft = SmsCampaign::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(SmsCampaign::STATUS_DRAFT, $draft->status);

        $this->actingAs($admin)
            ->from(route('sms.campaigns.show', $draft))
            ->post(route('sms.campaigns.dispatch', $draft))
            ->assertRedirect(route('sms.campaigns.show', $draft))
            ->assertSessionHasErrors('campaign');

        $this->assertSame(SmsCampaign::STATUS_DRAFT, $draft->fresh()->status);
        $this->assertSame(0, NotificationOutbox::withoutGlobalScopes()->count());
    }

    public function test_campaign_recipient_and_daily_limits_are_enforced_per_school(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $otherSchool = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $this->sandboxSmsIntegration($school);
        Http::fake();

        $firstStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->attachGuardian($firstStudent, 'Limit Parent One', '+251911555011', true, true);
        $secondStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->attachGuardian($secondStudent, 'Limit Parent Two', '+251911555012', true, true);

        $this->updateCampaignSettings($school, [
            'sms_campaigns_enabled' => true,
            'sms_campaign_max_recipients' => 1,
            'sms_campaign_daily_limit' => 10,
        ]);

        $this->actingAs($admin)
            ->getJson(route('sms.campaigns.preview', ['audience' => 'parents']))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('limits.enabled', true)
            ->assertJsonPath('limits.max_recipients', 1)
            ->assertJsonPath('limits.daily_limit', 10)
            ->assertJsonPath('limits.queued_today', 0)
            ->assertJsonPath('limits.remaining_today', 10);

        $payload = [
            'name' => 'Per-campaign limit',
            'body' => 'Two recipients exceed the per-campaign limit.',
            'audience' => 'parents',
            'guardian_scope' => 'primary',
        ];

        $this->actingAs($admin)
            ->from(route('sms.campaigns.create'))
            ->post(route('sms.campaigns.store'), array_merge($payload, ['action' => 'send']))
            ->assertSessionHasErrors('campaign');

        $this->actingAs($admin)
            ->from(route('sms.campaigns.create'))
            ->post(route('sms.campaigns.store'), array_merge($payload, [
                'action' => 'schedule',
                'scheduled_at' => now()->addHour()->format('Y-m-d\TH:i'),
            ]))
            ->assertSessionHasErrors('campaign');

        $this->actingAs($admin)
            ->post(route('sms.campaigns.store'), array_merge($payload, ['action' => 'draft']))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $draft = SmsCampaign::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($admin)
            ->from(route('sms.campaigns.show', $draft))
            ->post(route('sms.campaigns.dispatch', $draft))
            ->assertSessionHasErrors('campaign');

        $this->assertSame(0, NotificationOutbox::withoutGlobalScopes()->count());

        // Other schools keep their own defaults.
        $otherLimits = app(SmsCampaignLimits::class)->limitsForSchool($otherSchool);
        $this->assertSame(SmsCampaignLimits::DEFAULT_MAX_RECIPIENTS, $otherLimits['max_recipients']);
        $this->assertSame(SmsCampaignLimits::DEFAULT_DAILY_LIMIT, $otherLimits['daily_limit']);

        // Two recipients fit the per-campaign limit but not a daily limit of one.
        $this->updateCampaignSettings($school, [
            'sms_campaign_max_recipients' => 2,
            'sms_campaign_daily_limit' => 1,
        ]);

        $this->actingAs($admin)
            ->from(route('sms.campaigns.create'))
            ->post(route('sms.campaigns.store'), array_merge($payload, ['action' => 'send']))
            ->assertSessionHasErrors('campaign');

        $this->assertSame(0, NotificationOutbox::withoutGlobalScopes()->count());

        // A daily limit of two accepts the campaign once, blocks a second one today, and resets tomorrow.
        $this->updateCampaignSettings($school, ['sms_campaign_daily_limit' => 2]);

        $this->actingAs($admin)
            ->post(route('sms.campaigns.store'), array_merge($payload, [
                'name' => 'Daily limit first send',
                'action' => 'send',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $firstSend = SmsCampaign::withoutGlobalScopes()->where('name', 'Daily limit first send')->firstOrFail();

        $this->assertSame(SmsCampaign::STATUS_DISPATCHED, $firstSend->status);
        $this->assertSame(2, NotificationOutbox::withoutGlobalScopes()->where('event_type', 'sms.campaign')->count());

        $this->actingAs($admin)
            ->from(route('sms.campaigns.create'))
            ->post(route('sms.campaigns.store'), array_merge($payload, [
                'name' => 'Daily limit blocked second send',
                'action' => 'send',
            ]))
            ->assertSessionHasErrors('campaign');

        $this->assertSame(0, SmsCampaign::withoutGlobalScopes()->where('name', 'Daily limit blocked second send')->count());

        $this->travel(1)->days();

        $this->actingAs($admin)
            ->post(route('sms.campaigns.store'), array_merge($payload, [
                'name' => 'Daily limit next day send',
                'action' => 'send',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            SmsCampaign::STATUS_DISPATCHED,
            SmsCampaign::withoutGlobalScopes()->where('name', 'Daily limit next day send')->firstOrFail()->status,
        );
    }

    public function test_scheduler_defers_scheduled_campaigns_for_daily_limit_or_switch_and_fails_permanent_blocks(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create(['code' => 'SCHLIM']);
        $admin = $this->userWithRole($school, 'school_admin');
        $structure = $this->academicSetup($school);
        $this->sandboxSmsIntegration($school);
        Http::fake();

        $firstStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->attachGuardian($firstStudent, 'Deferred Parent One', '+251911555021', true, true);
        $secondStudent = $this->enrolledStudent($school, $structure['year'], $structure['grade'], $structure['section']);
        $this->attachGuardian($secondStudent, 'Deferred Parent Two', '+251911555022', true, true);

        $future = now()->addHour()->startOfMinute();

        $this->actingAs($admin)
            ->post(route('sms.campaigns.store'), [
                'name' => 'Deferred scheduled campaign',
                'body' => 'This scheduled campaign will wait for limits.',
                'audience' => 'parents',
                'action' => 'schedule',
                'scheduled_at' => $future->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $scheduled = SmsCampaign::withoutGlobalScopes()->where('name', 'Deferred scheduled campaign')->firstOrFail();
        $this->assertSame(SmsCampaign::STATUS_SCHEDULED, $scheduled->status);
        $this->assertSame(2, $scheduled->recipient_count);

        // Another campaign already queues two messages today.
        $this->actingAs($admin)
            ->post(route('sms.campaigns.store'), [
                'name' => 'Today quota consumer',
                'body' => 'Consumes the daily quota.',
                'audience' => 'parents',
                'action' => 'send',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame(2, NotificationOutbox::withoutGlobalScopes()->where('event_type', 'sms.campaign')->count());

        $this->updateCampaignSettings($school, ['sms_campaign_daily_limit' => 2]);
        $this->travel(2)->hours();

        $exitCode = Artisan::call('sms:dispatch-scheduled');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('1 deferred', $output);
        $this->assertStringContainsString('Daily bulk SMS limit reached', $output);
        $this->assertSame(SmsCampaign::STATUS_SCHEDULED, $scheduled->fresh()->status);
        $this->assertSame(2, NotificationOutbox::withoutGlobalScopes()->where('event_type', 'sms.campaign')->count());

        // A disabled school switch defers the campaign even after the daily quota resets.
        $this->updateCampaignSettings($school, [
            'sms_campaigns_enabled' => false,
            'sms_campaign_daily_limit' => 10,
        ]);
        $this->travel(1)->days();

        $exitCode = Artisan::call('sms:dispatch-scheduled');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('1 deferred', $output);
        $this->assertStringContainsString('Bulk SMS campaigns are disabled', $output);
        $this->assertSame(SmsCampaign::STATUS_SCHEDULED, $scheduled->fresh()->status);
        $this->assertSame(2, NotificationOutbox::withoutGlobalScopes()->where('event_type', 'sms.campaign')->count());

        // Lowering the per-campaign limit below the scheduled audience fails the campaign visibly.
        $this->updateCampaignSettings($school, [
            'sms_campaigns_enabled' => true,
            'sms_campaign_max_recipients' => 1,
        ]);

        $exitCode = Artisan::call('sms:dispatch-scheduled');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('1 failed', $output);
        $this->assertStringContainsString('exceeding the school limit of 1 recipient(s)', $output);

        $scheduled->refresh();
        $this->assertSame(SmsCampaign::STATUS_FAILED, $scheduled->status);
        $this->assertStringContainsString('exceeding the school limit', (string) $scheduled->failure_reason);
        $this->assertSame(2, NotificationOutbox::withoutGlobalScopes()->where('event_type', 'sms.campaign')->count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sms.campaign_failed',
            'school_id' => $school->id,
            'model_id' => $scheduled->id,
        ]);

        $this->actingAs($admin)
            ->get(route('sms.campaigns.show', $scheduled))
            ->assertOk()
            ->assertSee('Campaign job failed')
            ->assertSee('exceeding the school limit');
    }

    public function test_settings_page_saves_bulk_campaign_switch_and_limits(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $admin = $this->userWithRole($school, 'school_admin');

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Bulk SMS campaign controls')
            ->assertSee('Allow bulk SMS campaigns to be queued for this school')
            ->assertSee('Max recipients per campaign');

        $payload = [
            'name' => $school->name,
            'address' => $school->address ?: 'Bole Road',
            'promotion_min_average' => 50,
            'promotion_min_attendance' => 75,
            'lms_access_fee' => 500,
            'currency' => 'ETB',
            'student_number_format' => StudentNumberGenerator::DEFAULT_FORMAT,
            'sms_campaigns_enabled' => '1',
            'sms_campaign_max_recipients' => 25,
            'sms_campaign_daily_limit' => 100,
        ];

        $this->actingAs($admin)
            ->post(route('settings.school.update'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $school->refresh();
        $this->assertTrue((bool) $school->setting('sms_campaigns_enabled'));
        $this->assertSame(25, $school->setting('sms_campaign_max_recipients'));
        $this->assertSame(100, $school->setting('sms_campaign_daily_limit'));

        $this->actingAs($admin)
            ->post(route('settings.school.update'), array_merge($payload, [
                'sms_campaigns_enabled' => '0',
                'sms_campaign_max_recipients' => 0,
                'sms_campaign_daily_limit' => 0,
            ]))
            ->assertSessionHasErrors(['sms_campaign_max_recipients', 'sms_campaign_daily_limit']);

        $this->assertSame(25, $school->fresh()->setting('sms_campaign_max_recipients'));
    }
}
