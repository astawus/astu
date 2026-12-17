<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(protected PaymentManager $manager) {}

    /**
     * Initiate an online payment through the school's live or sandbox gateway.
     *
     * The resulting payment is always pending: callbacks and reconciliation can only
     * attach evidence, never verify a payment.
     *
     * @param  array<string, mixed>  $intent
     * @return array{payment: Payment, gateway: string, mode: string, status: string, redirect_url: ?string, provider_reference: ?string, message: string}
     */
    public function initiateOnlinePayment(Invoice $invoice, array $intent, User $submitter): array
    {
        $gateway = $this->manager->gatewayFor((int) $invoice->school_id);

        if (! $gateway) {
            throw ValidationException::withMessages([
                'payment' => $this->manager->unconfiguredReason((int) $invoice->school_id),
            ]);
        }

        $amount = round((float) ($intent['amount'] ?? $invoice->balance), 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'The payment amount must be greater than zero.']);
        }

        if ($amount > (float) $invoice->balance + 0.001) {
            throw ValidationException::withMessages(['amount' => 'The payment cannot exceed the outstanding balance on this invoice.']);
        }

        $reference = 'PAY-'.$invoice->invoice_number.'-'.strtoupper(Str::random(6));

        $result = $gateway->initiate($invoice, [
            'amount' => $amount,
            'currency' => $intent['currency'] ?? ($invoice->currency ?: 'ETB'),
            'reference' => $reference,
            'phone' => $intent['phone'] ?? null,
            'channel' => $intent['channel'] ?? 'api',
        ]);

        $status = (string) ($result['status'] ?? 'failed');

        if (! empty($result['error']) || ! in_array($status, ['initiated', 'pending', 'sandbox_initiated'], true)) {
            throw ValidationException::withMessages([
                'payment' => 'The payment provider rejected the initiation: '.($result['error'] ?? 'unexpected response.'),
            ]);
        }

        $providerReference = isset($result['provider_reference']) && $result['provider_reference'] !== ''
            ? (string) $result['provider_reference']
            : null;

        if ($providerReference !== null && Payment::withoutGlobalScopes()
            ->where('school_id', $invoice->school_id)
            ->where('method', $gateway->name())
            ->where('provider_transaction_id', $providerReference)
            ->exists()) {
            throw ValidationException::withMessages([
                'payment' => 'The payment provider returned a transaction reference that is already recorded.',
            ]);
        }

        $payment = DB::transaction(function () use ($invoice, $gateway, $amount, $providerReference, $reference, $intent, $submitter) {
            return Payment::withoutGlobalScopes()->create([
                'school_id' => $invoice->school_id,
                'invoice_id' => $invoice->id,
                'student_id' => $invoice->student_id,
                'amount' => $amount,
                'method' => $gateway->name(),
                'provider_transaction_id' => $providerReference,
                'reference' => $reference,
                'payer_phone' => $intent['phone'] ?? null,
                'paid_at' => now(),
                'status' => 'pending',
                'notes' => "Online payment initiated via {$gateway->name()} ({$gateway->mode()}) gateway. A finance officer must verify it.",
                'submitted_by' => $submitter->id,
            ]);
        });

        $message = $gateway->mode() === 'sandbox'
            ? 'Sandbox payment initiated. No real payment was started and no money moved; the payment remains pending until a finance officer verifies it.'
            : 'Payment initiation submitted to the provider. The payment remains pending until the provider callback is received and a finance officer verifies it.';

        return [
            'payment' => $payment,
            'gateway' => $gateway->name(),
            'mode' => $gateway->mode(),
            'status' => $status,
            'redirect_url' => isset($result['redirect_url']) ? (string) $result['redirect_url'] : null,
            'provider_reference' => $providerReference,
            'message' => $message,
        ];
    }
}
