<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentWebhook;
use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentSandboxWebhookTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function sandboxPaymentIntegration(School $school, string $provider = 'telebirr', string $secret = 'test-pay-webhook-secret'): Integration
    {
        return Integration::query()->create([
            'school_id' => $school->id,
            'type' => 'payment',
            'provider' => $provider,
            'is_enabled' => true,
            'mode' => 'sandbox',
            'config' => [
                'webhook_secret' => $secret,
                'merchant_id' => 'SBX-MERCHANT-'.$school->id,
                'short_code' => 'SBX',
            ],
        ]);
    }

    /**
     * @return array{0: School, 1: Student, 2: Invoice}
     */
    protected function schoolWithInvoice(float $amount = 500): array
    {
        $school = School::factory()->create();
        $student = Student::factory()->forSchool($school)->create();
        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => $amount,
            'amount_paid' => 0,
            'balance' => $amount,
            'currency' => 'ETB',
            'status' => 'unpaid',
        ]);

        return [$school, $student, $invoice];
    }

    protected function pendingPayment(Invoice $invoice, string $method = 'telebirr', ?string $transactionId = 'SBX-TX-1', ?string $reference = null, array $overrides = []): Payment
    {
        $timestamps = array_intersect_key($overrides, array_flip(['created_at', 'updated_at']));
        $overrides = array_diff_key($overrides, $timestamps);

        $payment = Payment::withoutGlobalScopes()->create(array_merge([
            'school_id' => $invoice->school_id,
            'invoice_id' => $invoice->id,
            'student_id' => $invoice->student_id,
            'amount' => (float) $invoice->amount,
            'method' => $method,
            'provider_transaction_id' => $transactionId,
            'reference' => $reference ?? 'REF-'.$transactionId,
            'payer_phone' => '+251911000200',
            'paid_at' => now(),
            'status' => 'pending',
        ], $overrides));

        if ($timestamps !== []) {
            Payment::withoutGlobalScopes()->whereKey($payment->id)->update($timestamps);
            $payment->refresh();
        }

        return $payment;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function callbackPayload(Payment $payment, array $overrides = []): string
    {
        $invoice = Invoice::withoutGlobalScopes()->findOrFail($payment->invoice_id);

        return json_encode(array_merge([
            'provider_transaction_id' => $payment->provider_transaction_id,
            'status' => 'confirmed',
            'amount' => (float) $payment->amount,
            'currency' => $invoice->currency ?: 'ETB',
            'invoice_number' => $invoice->invoice_number,
            'reference' => $payment->reference,
            'payer_phone' => $payment->payer_phone,
            'school_id' => $payment->school_id,
        ], $overrides), JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    /**
     * @return array<string, string>
     */
    protected function signedPaymentHeaders(string $rawBody, string $secret, ?string $signature = null): array
    {
        return [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_IEMS_SIGNATURE' => $signature ?? 'sha256='.hash_hmac('sha256', $rawBody, $secret),
        ];
    }

    public function test_sandbox_portal_initiation_creates_only_a_pending_payment_and_never_contacts_a_provider(): void
    {
        $this->seedAccessControl();

        [$school, $student, $invoice] = $this->schoolWithInvoice(500);
        $this->sandboxPaymentIntegration($school);
        $learner = $this->studentUser($school, $student);

        Sanctum::actingAs($learner, ['api']);

        $response = $this->postJson('/api/v1/portal/student/invoices/'.$invoice->id.'/payments/initiate', [
            'amount' => 500,
            'payer_phone' => '+251911000100',
        ])->assertCreated()
            ->assertJsonPath('gateway.name', 'telebirr')
            ->assertJsonPath('gateway.mode', 'sandbox')
            ->assertJsonPath('gateway.status', 'sandbox_initiated')
            ->assertJsonPath('redirect_url', null)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.method', 'telebirr');

        $providerReference = $response->json('provider_reference');
        $this->assertStringStartsWith('SBX-', (string) $providerReference);

        Http::assertNothingSent();

        $payment = Payment::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('pending', $payment->status);
        $this->assertSame('telebirr', $payment->method);
        $this->assertSame($providerReference, $payment->provider_transaction_id);
        $this->assertNull($payment->verified_by);
        $this->assertNull($payment->verified_at);
        $this->assertSame($learner->id, $payment->submitted_by);
        $this->assertStringContainsString('Sandbox payment initiated', (string) $response->json('message'));

        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('0.00', $invoice->amount_paid);
        $this->assertSame('500.00', $invoice->balance);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'finance.payment_initiated',
            'school_id' => $school->id,
            'model_id' => $payment->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'finance.payment_verified']);
    }

    public function test_initiation_without_a_live_or_sandbox_gateway_fails_honestly(): void
    {
        $this->seedAccessControl();

        [$school, $student, $invoice] = $this->schoolWithInvoice(500);
        Integration::query()->create([
            'school_id' => $school->id,
            'type' => 'payment',
            'provider' => 'telebirr',
            'is_enabled' => true,
            'mode' => 'test',
            'config' => [],
        ]);

        $learner = $this->studentUser($school, $student);
        Sanctum::actingAs($learner, ['api']);

        $this->postJson('/api/v1/portal/student/invoices/'.$invoice->id.'/payments/initiate', [
            'amount' => 500,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('payment');

        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
        Http::assertNothingSent();
    }

    public function test_portal_web_invoice_pages_show_online_gateway_state_and_sandbox_initiation_creates_pending_payment(): void
    {
        $this->seedAccessControl();

        [$school, $student, $invoice] = $this->schoolWithInvoice(500);
        $learner = $this->studentUser($school, $student);
        $parentUser = $this->userWithRole($school, 'parent');
        $guardian = Guardian::factory()->verified()->create(['user_id' => $parentUser->id]);
        $guardian->students()->attach($student->id, [
            'relationship' => 'parent',
            'is_primary' => true,
            'is_emergency' => false,
        ]);

        // With no payment integration the invoice page explains why online payment is unavailable.
        $this->actingAs($learner)
            ->get(route('portal.student.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('No payment integration is configured for this school')
            ->assertDontSee('Initiate online payment');

        $this->sandboxPaymentIntegration($school);

        $this->actingAs($learner)
            ->get(route('portal.student.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Initiate online payment')
            ->assertSee('Sandbox mode');

        $this->actingAs($learner)
            ->post(route('portal.student.invoices.initiate', $invoice), [
                'amount' => 200,
                'payer_phone' => '+251911000100',
            ])
            ->assertRedirect(route('portal.student.invoices.show', $invoice))
            ->assertSessionHas('success');

        $this->assertSame(1, Payment::withoutGlobalScopes()->count());

        $studentPayment = Payment::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('pending', $studentPayment->status);
        $this->assertSame('telebirr', $studentPayment->method);
        $this->assertSame('200.00', $studentPayment->amount);
        $this->assertStringStartsWith('SBX-', (string) $studentPayment->provider_transaction_id);
        $this->assertNull($studentPayment->verified_by);
        $this->assertSame($learner->id, $studentPayment->submitted_by);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'finance.payment_initiated',
            'school_id' => $school->id,
            'model_id' => $studentPayment->id,
        ]);

        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('0.00', $invoice->amount_paid);
        $this->assertSame('500.00', $invoice->balance);

        // Validation and ownership guard the web initiation route.
        $this->actingAs($learner)
            ->post(route('portal.student.invoices.initiate', $invoice), ['amount' => 600])
            ->assertSessionHasErrors('amount');

        $otherStudent = Student::factory()->forSchool($school)->create();
        $otherInvoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $otherStudent->id,
            'amount' => 500,
            'amount_paid' => 0,
            'balance' => 500,
            'currency' => 'ETB',
            'status' => 'unpaid',
        ]);

        $this->actingAs($learner)
            ->post(route('portal.student.invoices.initiate', $otherInvoice), ['amount' => 100])
            ->assertForbidden();

        // A linked guardian can initiate an online payment for the child's invoice.
        $this->actingAs($parentUser)
            ->get(route('portal.parent.invoices.show', [$student, $invoice]))
            ->assertOk()
            ->assertSee('Initiate online payment');

        $this->actingAs($parentUser)
            ->post(route('portal.parent.invoices.initiate', [$student, $invoice]), [
                'amount' => 300,
                'payer_phone' => '+251911000200',
            ])
            ->assertRedirect(route('portal.parent.invoices.show', [$student, $invoice]))
            ->assertSessionHas('success');

        $this->assertSame(2, Payment::withoutGlobalScopes()->count());

        $parentPayment = Payment::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('pending', $parentPayment->status);
        $this->assertSame('300.00', $parentPayment->amount);
        $this->assertSame($parentUser->id, $parentPayment->submitted_by);

        $this->actingAs($parentUser)
            ->post(route('portal.parent.invoices.initiate', [$otherStudent, $otherInvoice]), ['amount' => 100])
            ->assertForbidden();

        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('0.00', $invoice->amount_paid);
        $this->assertSame('500.00', $invoice->balance);
        Http::assertNothingSent();
    }

    public function test_portal_web_online_initiation_without_a_gateway_reports_the_reason_without_recording_a_payment(): void
    {
        $this->seedAccessControl();

        [$school, $student, $invoice] = $this->schoolWithInvoice(500);
        Integration::query()->create([
            'school_id' => $school->id,
            'type' => 'payment',
            'provider' => 'telebirr',
            'is_enabled' => true,
            'mode' => 'test',
            'config' => [],
        ]);
        $learner = $this->studentUser($school, $student);

        $this->actingAs($learner)
            ->from(route('portal.student.invoices.show', $invoice))
            ->post(route('portal.student.invoices.initiate', $invoice), ['amount' => 100])
            ->assertRedirect(route('portal.student.invoices.show', $invoice))
            ->assertSessionHasErrors('payment');

        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
        Http::assertNothingSent();
    }

    public function test_signed_confirmed_callback_keeps_payment_pending_audits_and_finance_verification_is_still_required(): void
    {
        $this->seedAccessControl();

        [$school, $student, $invoice] = $this->schoolWithInvoice(500);
        $secret = 'test-pay-webhook-secret';
        $this->sandboxPaymentIntegration($school, 'telebirr', $secret);
        $payment = $this->pendingPayment($invoice, 'telebirr', 'SBX-CONFIRM-1');

        $raw = $this->callbackPayload($payment);

        $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], $this->signedPaymentHeaders($raw, $secret), $raw)
            ->assertOk()
            ->assertJsonPath('data.processed', true)
            ->assertJsonPath('data.payment_status', 'pending')
            ->assertJsonPath('data.verified', false);

        $payment->refresh();
        $this->assertSame('pending', $payment->status);
        $this->assertNull($payment->verified_by);
        $this->assertNull($payment->verified_at);
        $this->assertNull($payment->receipt_number);

        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('0.00', $invoice->amount_paid);
        $this->assertSame('500.00', $invoice->balance);

        $webhook = PaymentWebhook::query()->firstOrFail();
        $this->assertSame($school->id, $webhook->school_id);
        $this->assertSame('sandbox:telebirr', $webhook->provider);
        $this->assertSame('SBX-CONFIRM-1', $webhook->provider_transaction_id);
        $this->assertTrue($webhook->signature_valid);
        $this->assertTrue($webhook->processed);
        $this->assertNull($webhook->error);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'finance.webhook_matched_pending_verification',
            'school_id' => $school->id,
            'model_id' => $payment->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'finance.payment_verified']);

        // Duplicate callback is idempotent and creates no second webhook row.
        $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], $this->signedPaymentHeaders($raw, $secret), $raw)
            ->assertOk()
            ->assertJsonPath('data.duplicate', true);

        $this->assertSame(1, PaymentWebhook::query()->count());
        $this->assertSame('pending', $payment->fresh()->status);

        // A finance officer verifies through the API; that is the only path to verified.
        $officer = $this->userWithRole($school, 'finance_officer');
        Sanctum::actingAs($officer, ['api']);

        $this->postJson('/api/v1/finance/payments/'.$payment->id.'/verify')
            ->assertOk()
            ->assertJsonPath('data.status', 'verified');

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('500.00', $invoice->fresh()->amount_paid);
        $this->assertNotNull($payment->fresh()->verified_at);
        $this->assertSame($officer->id, $payment->fresh()->verified_by);
    }

    public function test_mismatched_callback_amount_currency_invoice_or_reference_is_quarantined_without_payment_change(): void
    {
        [$school, $student, $invoice] = $this->schoolWithInvoice(500);
        $secret = 'test-pay-webhook-secret';
        $this->sandboxPaymentIntegration($school, 'telebirr', $secret);

        $cases = [
            ['tx' => 'SBX-MIS-AMOUNT', 'overrides' => ['amount' => 499], 'error' => 'amount'],
            ['tx' => 'SBX-MIS-CURRENCY', 'overrides' => ['currency' => 'USD'], 'error' => 'currency'],
            ['tx' => 'SBX-MIS-INVOICE', 'overrides' => ['invoice_number' => 'INV-WRONG'], 'error' => 'invoice'],
            ['tx' => 'SBX-MIS-REFERENCE', 'overrides' => ['reference' => 'WRONG-REF'], 'error' => 'reference'],
        ];

        foreach ($cases as $case) {
            $payment = $this->pendingPayment($invoice, 'telebirr', $case['tx'], 'REF-'.$case['tx']);
            $raw = $this->callbackPayload($payment, $case['overrides']);

            $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], $this->signedPaymentHeaders($raw, $secret), $raw)
                ->assertStatus(202)
                ->assertJsonPath('data.quarantined', true)
                ->assertJsonPath('data.processed', false);

            $payment->refresh();
            $this->assertSame('pending', $payment->status);
            $this->assertNull($payment->verified_by);

            $webhook = PaymentWebhook::query()->where('provider_transaction_id', $case['tx'])->firstOrFail();
            $this->assertTrue($webhook->signature_valid);
            $this->assertFalse($webhook->processed);
            $this->assertStringContainsString($case['error'], (string) $webhook->error);

            $this->assertDatabaseMissing('audit_logs', [
                'action' => 'finance.webhook_matched_pending_verification',
                'model_id' => $payment->id,
            ]);
        }

        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('0.00', $invoice->amount_paid);
    }

    public function test_unknown_and_failed_callbacks_are_quarantined_and_failed_callbacks_never_auto_reject(): void
    {
        [$school, $student, $invoice] = $this->schoolWithInvoice(500);
        $secret = 'test-pay-webhook-secret';
        $this->sandboxPaymentIntegration($school, 'telebirr', $secret);

        $unknownRaw = json_encode([
            'provider_transaction_id' => 'SBX-UNKNOWN-1',
            'status' => 'confirmed',
            'amount' => 500,
            'currency' => 'ETB',
            'invoice_number' => $invoice->invoice_number,
            'reference' => 'REF-UNKNOWN',
            'school_id' => $school->id,
        ], JSON_UNESCAPED_SLASHES) ?: '{}';

        $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], $this->signedPaymentHeaders($unknownRaw, $secret), $unknownRaw)
            ->assertStatus(202)
            ->assertJsonPath('data.quarantined', true);

        $unknown = PaymentWebhook::query()->where('provider_transaction_id', 'SBX-UNKNOWN-1')->firstOrFail();
        $this->assertFalse($unknown->processed);
        $this->assertStringContainsString('No matching payment', (string) $unknown->error);
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());

        $payment = $this->pendingPayment($invoice, 'telebirr', 'SBX-FAILED-1');
        $failedRaw = $this->callbackPayload($payment, ['status' => 'failed']);

        $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], $this->signedPaymentHeaders($failedRaw, $secret), $failedRaw)
            ->assertStatus(202)
            ->assertJsonPath('data.quarantined', true);

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->verified_by);
        $failed = PaymentWebhook::query()->where('provider_transaction_id', 'SBX-FAILED-1')->firstOrFail();
        $this->assertFalse($failed->processed);
        $this->assertStringContainsString('never rejected automatically', (string) $failed->error);

        $pendingPayment = $this->pendingPayment($invoice, 'telebirr', 'SBX-PENDING-1');
        $pendingRaw = $this->callbackPayload($pendingPayment, ['status' => 'pending']);

        $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], $this->signedPaymentHeaders($pendingRaw, $secret), $pendingRaw)
            ->assertStatus(202);

        $this->assertSame('pending', $pendingPayment->fresh()->status);

        $weirdPayment = $this->pendingPayment($invoice, 'telebirr', 'SBX-WEIRD-1');
        $weirdRaw = $this->callbackPayload($weirdPayment, ['status' => 'chargeback-ish']);

        $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], $this->signedPaymentHeaders($weirdRaw, $secret), $weirdRaw)
            ->assertStatus(202);

        $this->assertStringContainsString('Unsupported callback status', (string) PaymentWebhook::query()->where('provider_transaction_id', 'SBX-WEIRD-1')->value('error'));
        $this->assertSame('pending', $weirdPayment->fresh()->status);

        $invalidJson = '{"broken":';
        $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], $this->signedPaymentHeaders($invalidJson, $secret), $invalidJson)
            ->assertStatus(202);

        $this->assertDatabaseHas('payment_webhooks', [
            'school_id' => $school->id,
            'provider' => 'sandbox:telebirr',
            'processed' => false,
        ]);
    }

    public function test_invalid_or_missing_signature_and_unknown_integration_are_rejected_before_processing(): void
    {
        [$school, $student, $invoice] = $this->schoolWithInvoice(500);
        $secret = 'test-pay-webhook-secret';
        $this->sandboxPaymentIntegration($school, 'telebirr', $secret);
        $payment = $this->pendingPayment($invoice, 'telebirr', 'SBX-SIG-1');

        $raw = $this->callbackPayload($payment);

        $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], $this->signedPaymentHeaders($raw, $secret, 'sha256=deadbeef'), $raw)
            ->assertStatus(400)
            ->assertJsonPath('message', 'Invalid callback signature.');

        $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], ['CONTENT_TYPE' => 'application/json'], $raw)
            ->assertStatus(400);

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame(2, PaymentWebhook::query()->count());
        $this->assertSame(0, PaymentWebhook::query()->where('signature_valid', true)->count());
        $this->assertSame(0, PaymentWebhook::query()->whereNotNull('provider_transaction_id')->count());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'finance.webhook_matched_pending_verification']);

        $this->call('POST', '/payments/callback/sandbox:cbe_birr', [], [], [], $this->signedPaymentHeaders($raw, $secret), $raw)
            ->assertNotFound();

        $this->call('POST', '/payments/callback/not_a_provider', [], [], [], $this->signedPaymentHeaders($raw, $secret), $raw)
            ->assertNotFound();

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_callback_for_already_verified_payment_records_webhook_but_never_changes_status(): void
    {
        [$school, $student, $invoice] = $this->schoolWithInvoice(500);
        $secret = 'test-pay-webhook-secret';
        $this->sandboxPaymentIntegration($school, 'telebirr', $secret);

        $payment = $this->pendingPayment($invoice, 'telebirr', 'SBX-DONE-1', null, [
            'status' => 'verified',
            'verified_at' => now(),
            'verified_by' => null,
            'receipt_number' => 'RCP-TEST-1',
        ]);
        $invoice->update(['amount_paid' => 500, 'balance' => 0, 'status' => 'paid']);

        $raw = $this->callbackPayload($payment);

        $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], $this->signedPaymentHeaders($raw, $secret), $raw)
            ->assertOk()
            ->assertJsonPath('data.processed', true)
            ->assertJsonPath('data.changed', false)
            ->assertJsonPath('data.payment_status', 'verified');

        $this->assertSame('verified', $payment->fresh()->status);
        $this->assertSame('RCP-TEST-1', $payment->fresh()->receipt_number);
        $this->assertDatabaseHas('payment_webhooks', [
            'provider_transaction_id' => 'SBX-DONE-1',
            'signature_valid' => true,
            'processed' => true,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'finance.webhook_ignored_final_status',
            'school_id' => $school->id,
            'model_id' => $payment->id,
        ]);
    }

    public function test_confirmed_callback_attaches_missing_provider_reference_by_payment_reference_and_keeps_payment_pending(): void
    {
        [$school, $student, $invoice] = $this->schoolWithInvoice(500);
        $secret = 'test-pay-webhook-secret';
        $this->sandboxPaymentIntegration($school, 'telebirr', $secret);

        $payment = $this->pendingPayment($invoice, 'telebirr', null, 'PAY-REF-ATTACH');
        $raw = $this->callbackPayload($payment, [
            'provider_transaction_id' => 'SBX-ATTACH-1',
            'reference' => 'PAY-REF-ATTACH',
        ]);

        $this->call('POST', '/payments/callback/sandbox:telebirr', [], [], [], $this->signedPaymentHeaders($raw, $secret), $raw)
            ->assertOk()
            ->assertJsonPath('data.processed', true)
            ->assertJsonPath('data.changed', true)
            ->assertJsonPath('data.payment_status', 'pending');

        $payment->refresh();
        $this->assertSame('SBX-ATTACH-1', $payment->provider_transaction_id);
        $this->assertSame('pending', $payment->status);
        $this->assertNull($payment->verified_by);
        $this->assertSame('unpaid', $invoice->fresh()->status);

        $this->assertDatabaseHas('payment_webhooks', [
            'provider' => 'sandbox:telebirr',
            'provider_transaction_id' => 'SBX-ATTACH-1',
            'processed' => true,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'finance.webhook_matched_pending_verification',
            'model_id' => $payment->id,
        ]);
    }

    public function test_sandbox_payment_commands_configure_simulate_callbacks_and_use_fixture(): void
    {
        $school = School::factory()->create(['code' => 'PAYCMD', 'name' => 'Payment Command School']);
        $student = Student::factory()->forSchool($school)->create();
        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 500,
            'amount_paid' => 0,
            'balance' => 500,
            'status' => 'unpaid',
        ]);

        $this->artisan('sandbox:configure', [
            '--school' => 'PAYCMD',
            '--type' => 'payment',
            '--payment-provider' => 'telebirr',
        ])->assertSuccessful();

        $integration = Integration::query()->where('type', 'payment')->firstOrFail();
        $this->assertSame('telebirr', $integration->provider);
        $this->assertSame('sandbox', $integration->mode);
        $this->assertNotEmpty($integration->config['webhook_secret']);

        $first = $this->pendingPayment($invoice, 'telebirr', 'SBX-CMD-1');

        $this->artisan('payments:simulate-callback', [
            '--school' => 'PAYCMD',
            '--payment' => $first->id,
            '--status' => 'confirmed',
        ])->expectsOutputToContain('HTTP 200')->assertSuccessful();

        $this->assertSame('pending', $first->fresh()->status);
        $this->assertDatabaseHas('payment_webhooks', [
            'provider_transaction_id' => 'SBX-CMD-1',
            'processed' => true,
        ]);

        $second = $this->pendingPayment($invoice, 'telebirr', 'SBX-CMD-2');

        $this->artisan('payments:simulate-callback', [
            '--school' => 'PAYCMD',
            '--payment' => $second->id,
            '--fixture' => 'payment-callback-success.json',
        ])->assertSuccessful();

        $this->assertSame('pending', $second->fresh()->status);
        $this->assertDatabaseHas('payment_webhooks', [
            'provider_transaction_id' => 'SBX-CMD-2',
            'processed' => true,
        ]);

        $third = $this->pendingPayment($invoice, 'telebirr', 'SBX-CMD-3');

        $this->artisan('payments:simulate-callback', [
            '--school' => 'PAYCMD',
            '--payment' => $third->id,
            '--bad-signature' => true,
        ])->expectsOutputToContain('HTTP 400')->assertFailed();

        $this->assertSame('pending', $third->fresh()->status);
        $this->assertDatabaseHas('payment_webhooks', [
            'provider_transaction_id' => null,
            'signature_valid' => false,
            'processed' => false,
        ]);

        $fourth = $this->pendingPayment($invoice, 'telebirr', 'SBX-CMD-4');

        $this->artisan('payments:simulate-callback', [
            '--school' => 'PAYCMD',
            '--payment' => $fourth->id,
            '--status' => 'failed',
            '--fixture' => 'payment-callback-failed.json',
        ])->assertSuccessful();

        $this->assertSame('pending', $fourth->fresh()->status);
        $this->assertDatabaseHas('payment_webhooks', [
            'provider_transaction_id' => 'SBX-CMD-4',
            'processed' => false,
        ]);
    }

    public function test_reconciliation_command_reports_sandbox_honestly_and_live_findings_flag_without_changing_status(): void
    {
        $school = School::factory()->create(['code' => 'RECON', 'name' => 'Reconciliation School']);
        $student = Student::factory()->forSchool($school)->create();
        $invoice = Invoice::factory()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'amount' => 500,
            'amount_paid' => 0,
            'balance' => 500,
            'status' => 'unpaid',
        ]);

        $this->sandboxPaymentIntegration($school, 'telebirr', 'recon-sandbox-secret');
        $sandboxPayment = $this->pendingPayment($invoice, 'telebirr', 'SBX-RECON-1', null, [
            'created_at' => now()->subMinutes(30),
            'updated_at' => now()->subMinutes(30),
        ]);

        $this->artisan('payments:reconcile', ['--school' => 'RECON', '--minutes' => 15])
            ->expectsOutputToContain('sandbox_no_ledger')
            ->expectsOutputToContain('No payment status was changed')
            ->assertSuccessful();

        $this->assertSame('pending', $sandboxPayment->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'finance.reconciliation_flagged',
            'model_id' => $sandboxPayment->id,
        ]);

        // Now test a live integration with a mocked provider verification endpoint.
        $school->update(['code' => 'RECONLIVE']);
        Integration::query()->where('school_id', $school->id)->update(['is_enabled' => false]);

        Integration::query()->create([
            'school_id' => $school->id,
            'type' => 'payment',
            'provider' => 'telebirr',
            'is_enabled' => true,
            'mode' => 'live',
            'config' => [
                'base_url' => 'https://pay.example.test',
                'api_key' => 'live-api-key',
                'merchant_id' => 'MERCHANT-1',
                'short_code' => 'SC1',
                'webhook_secret' => 'live-webhook-secret',
                'verify_path' => 'payments/verify',
            ],
        ]);

        $livePayment = $this->pendingPayment($invoice, 'telebirr', 'LIVE-RECON-1', null, [
            'created_at' => now()->subMinutes(30),
            'updated_at' => now()->subMinutes(30),
        ]);

        Http::fake([
            'pay.example.test/*' => Http::response([
                'status' => 'completed',
                'provider_transaction_id' => 'LIVE-RECON-1',
                'amount' => 500,
            ], 200),
        ]);

        $this->artisan('payments:reconcile', ['--school' => 'RECONLIVE', '--minutes' => 15])
            ->expectsOutputToContain('confirmed')
            ->assertSuccessful();

        Http::assertSent(fn (ClientRequest $request) => str_starts_with($request->url(), 'https://pay.example.test/payments/verify')
            && $request->hasHeader('Authorization', 'Bearer live-api-key'));

        $livePayment->refresh();
        $this->assertSame('pending', $livePayment->status);
        $this->assertNull($livePayment->verified_by);
        $this->assertNull($livePayment->verified_at);
        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->assertSame('0.00', $invoice->fresh()->amount_paid);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'finance.reconciliation_flagged',
            'school_id' => $school->id,
            'model_id' => $livePayment->id,
        ]);

        // Dry run on a second stale payment writes no audit flag.
        $dryPayment = $this->pendingPayment($invoice, 'telebirr', 'LIVE-RECON-2', null, [
            'created_at' => now()->subMinutes(45),
            'updated_at' => now()->subMinutes(45),
        ]);

        $this->artisan('payments:reconcile', ['--school' => 'RECONLIVE', '--minutes' => 15, '--dry-run' => true])
            ->assertSuccessful();

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'finance.reconciliation_flagged',
            'model_id' => $dryPayment->id,
        ]);
        $this->assertSame('pending', $dryPayment->fresh()->status);
    }
}
