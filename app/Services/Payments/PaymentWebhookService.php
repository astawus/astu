<?php

namespace App\Services\Payments;

use App\Models\Integration;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentWebhook;
use App\Support\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class PaymentWebhookService
{
    public function __construct(protected PaymentManager $manager) {}

    /**
     * Process a payment provider callback.
     *
     * Business rules enforced here:
     *  - a callback can never verify or reject a payment; only a finance officer can
     *  - unsigned or incorrectly signed callbacks are rejected without processing
     *  - mismatched or unknown callbacks are quarantined with an error reason
     *  - duplicate callbacks are idempotent through the unique (provider, transaction) index
     *  - a matched confirmation only attaches a missing provider reference and audits the event
     *
     * @param  array<string, mixed>  $headers
     * @return array{http_status: int, payload: array<string, mixed>}
     */
    public function handle(string $providerSegment, array $headers, string $rawBody): array
    {
        $hint = json_decode($rawBody, true);
        $hint = is_array($hint) ? $hint : [];

        $resolution = $this->resolveIntegration($providerSegment, $hint);

        if ($resolution['status'] !== 'ok') {
            $webhook = PaymentWebhook::query()->create([
                'school_id' => $resolution['school_id'],
                'provider' => mb_substr($providerSegment, 0, 40),
                'provider_transaction_id' => null,
                'payload' => $rawBody,
                'signature_valid' => false,
                'processed' => false,
                'error' => $resolution['message'],
            ]);

            return [
                'http_status' => $resolution['http_status'],
                'payload' => [
                    'message' => $resolution['message'],
                    'webhook_id' => $webhook->id,
                ],
            ];
        }

        /** @var Integration $integration */
        $integration = $resolution['integration'];
        $mode = $resolution['mode'];
        $webhookProvider = $mode === 'sandbox' ? 'sandbox:'.$integration->provider : $integration->provider;

        $adapter = $this->manager->adapterForIntegration($integration);

        if (! $adapter) {
            $webhook = PaymentWebhook::query()->create([
                'school_id' => $integration->school_id,
                'provider' => $webhookProvider,
                'payload' => $rawBody,
                'signature_valid' => false,
                'processed' => false,
                'error' => 'The payment integration has no callback adapter for its current mode.',
            ]);

            return [
                'http_status' => 422,
                'payload' => [
                    'message' => 'This payment integration is not configured to accept callbacks.',
                    'webhook_id' => $webhook->id,
                ],
            ];
        }

        $config = $integration->config ?? [];

        if (! $adapter->verifySignature($headers, $rawBody, $config)) {
            $webhook = PaymentWebhook::query()->create([
                'school_id' => $integration->school_id,
                'provider' => $webhookProvider,
                'payload' => $rawBody,
                'signature_valid' => false,
                'processed' => false,
                'error' => 'Invalid callback signature.',
            ]);

            return [
                'http_status' => 400,
                'payload' => [
                    'message' => 'Invalid callback signature.',
                    'webhook_id' => $webhook->id,
                ],
            ];
        }

        $parsed = $adapter->parseCallback($headers, $rawBody, $config);
        $status = (string) ($parsed['status'] ?? 'unknown');
        $transactionId = isset($parsed['provider_transaction_id']) && $parsed['provider_transaction_id'] !== null
            ? trim((string) $parsed['provider_transaction_id'])
            : null;
        $transactionId = $transactionId === '' ? null : $transactionId;

        if ($transactionId !== null && PaymentWebhook::query()
            ->where('provider', $webhookProvider)
            ->where('provider_transaction_id', $transactionId)
            ->exists()) {
            return [
                'http_status' => 200,
                'payload' => [
                    'message' => 'Duplicate callback ignored; this provider transaction has already been recorded.',
                    'data' => [
                        'duplicate' => true,
                        'processed' => false,
                    ],
                ],
            ];
        }

        try {
            $webhook = PaymentWebhook::query()->create([
                'school_id' => $integration->school_id,
                'provider' => $webhookProvider,
                'provider_transaction_id' => $transactionId,
                'payload' => $rawBody,
                'signature_valid' => true,
                'processed' => false,
                'error' => null,
            ]);
        } catch (QueryException) {
            return [
                'http_status' => 200,
                'payload' => [
                    'message' => 'Duplicate callback ignored; this provider transaction has already been recorded.',
                    'data' => [
                        'duplicate' => true,
                        'processed' => false,
                    ],
                ],
            ];
        }

        if ($status === 'invalid') {
            return $this->quarantine($webhook, $parsed['error'] ?? 'The callback body is not valid JSON.');
        }

        if (! in_array($status, ['confirmed', 'failed', 'pending'], true)) {
            return $this->quarantine($webhook, "Unsupported callback status '{$status}'.");
        }

        return DB::transaction(function () use ($webhook, $parsed, $status, $transactionId, $integration) {
            $webhook = PaymentWebhook::query()->lockForUpdate()->findOrFail($webhook->id);
            $schoolId = (int) $integration->school_id;

            if ($status === 'failed') {
                return $this->quarantine(
                    $webhook,
                    'Provider reported a failed payment callback. Payments are never rejected automatically; a finance officer must review this transaction.',
                );
            }

            if ($status === 'pending') {
                return $this->quarantine(
                    $webhook,
                    'Provider reports the transaction is still pending; no payment state was changed.',
                );
            }

            $payment = $this->matchPayment($integration, $parsed, $transactionId);

            if (! $payment) {
                return $this->quarantine(
                    $webhook,
                    'No matching payment was found for this callback within the school.',
                );
            }

            $mismatch = $this->mismatchReason($payment, $parsed, $transactionId);

            if ($mismatch !== null) {
                return $this->quarantine($webhook, $mismatch);
            }

            if ($payment->status !== 'pending') {
                $webhook->update(['processed' => true, 'error' => null]);

                Audit::log(
                    'finance.webhook_ignored_final_status',
                    $payment,
                    "Signed callback (webhook #{$webhook->id}) arrived for payment #{$payment->id} already in status {$payment->status}; no state change applied",
                    [],
                    ['status' => $payment->status],
                    $schoolId,
                );

                return [
                    'http_status' => 200,
                    'payload' => [
                        'message' => "Callback recorded. Payment is already {$payment->status}; no state change was applied.",
                        'data' => [
                            'webhook_id' => $webhook->id,
                            'payment_id' => $payment->id,
                            'payment_status' => $payment->status,
                            'processed' => true,
                            'changed' => false,
                        ],
                    ],
                ];
            }

            $changed = false;

            if ($payment->provider_transaction_id === null && $transactionId !== null) {
                $duplicateReference = Payment::withoutGlobalScopes()
                    ->where('school_id', $schoolId)
                    ->where('method', $integration->provider)
                    ->where('provider_transaction_id', $transactionId)
                    ->where('id', '!=', $payment->id)
                    ->exists();

                if ($duplicateReference) {
                    return $this->quarantine(
                        $webhook,
                        'The provider transaction id is already attached to another payment in this school.',
                    );
                }

                $payment->update(['provider_transaction_id' => $transactionId]);
                $changed = true;
            }

            $webhook->update(['processed' => true, 'error' => null]);

            Audit::log(
                'finance.webhook_matched_pending_verification',
                $payment,
                "Provider callback confirmed transaction {$transactionId}; payment #{$payment->id} remains pending finance verification",
                [],
                ['provider_transaction_id' => $payment->provider_transaction_id, 'status' => 'pending'],
                $schoolId,
            );

            return [
                'http_status' => 200,
                'payload' => [
                    'message' => 'Callback recorded. The payment remains pending until a finance officer verifies it.',
                    'data' => [
                        'webhook_id' => $webhook->id,
                        'payment_id' => $payment->id,
                        'payment_status' => 'pending',
                        'verified' => false,
                        'changed' => $changed,
                        'processed' => true,
                    ],
                ],
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $hint
     * @return array{status: string, integration?: Integration, mode?: string, http_status: int, message: string, school_id: ?int}
     */
    protected function resolveIntegration(string $providerSegment, array $hint): array
    {
        $explicitSandbox = str_starts_with($providerSegment, 'sandbox:');
        $baseProvider = $explicitSandbox ? substr($providerSegment, strlen('sandbox:')) : $providerSegment;

        if (! in_array($baseProvider, PaymentManager::ONLINE_PROVIDERS, true)) {
            return [
                'status' => 'unknown',
                'http_status' => 404,
                'message' => 'Unknown payment provider for this callback.',
                'school_id' => null,
            ];
        }

        $schoolIdHint = isset($hint['school_id']) && is_numeric($hint['school_id']) ? (int) $hint['school_id'] : null;
        $schoolCodeHint = isset($hint['school_code']) && is_string($hint['school_code']) ? $hint['school_code'] : null;
        $merchantHint = isset($hint['merchant_id']) ? (string) $hint['merchant_id'] : null;

        $modes = $explicitSandbox ? ['sandbox'] : ['live', 'sandbox'];

        foreach ($modes as $mode) {
            $query = Integration::query()
                ->where('type', 'payment')
                ->where('provider', $baseProvider)
                ->where('mode', $mode)
                ->where('is_enabled', true);

            if ($schoolIdHint) {
                $query->where('school_id', $schoolIdHint);
            } elseif ($schoolCodeHint) {
                $query->whereHas('school', fn ($school) => $school->where('code', $schoolCodeHint));
            }

            $candidates = $query->orderBy('id')->get();

            if ($candidates->isEmpty()) {
                continue;
            }

            if ($merchantHint !== null && $merchantHint !== '') {
                $filtered = $candidates->filter(
                    fn (Integration $integration) => (string) (($integration->config ?? [])['merchant_id'] ?? '') === $merchantHint
                );

                if ($filtered->isNotEmpty()) {
                    $candidates = $filtered->values();
                }
            }

            if ($candidates->count() > 1) {
                return [
                    'status' => 'ambiguous',
                    'http_status' => 422,
                    'message' => 'The callback could not be matched to a single school integration. Include school_id, school_code or merchant_id in the payload.',
                    'school_id' => null,
                ];
            }

            return [
                'status' => 'ok',
                'integration' => $candidates->first(),
                'mode' => $mode,
                'http_status' => 200,
                'message' => 'Matched.',
                'school_id' => (int) $candidates->first()->school_id,
            ];
        }

        return [
            'status' => 'unknown',
            'http_status' => 404,
            'message' => 'No enabled payment integration matches this callback.',
            'school_id' => $schoolIdHint,
        ];
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    protected function matchPayment(Integration $integration, array $parsed, ?string $transactionId): ?Payment
    {
        $schoolId = (int) $integration->school_id;
        $method = $integration->provider;

        if ($transactionId !== null) {
            $payment = Payment::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->where('method', $method)
                ->where('provider_transaction_id', $transactionId)
                ->first();

            if ($payment) {
                return $payment;
            }
        }

        $reference = isset($parsed['reference']) && $parsed['reference'] !== null ? trim((string) $parsed['reference']) : null;

        if ($reference !== null && $reference !== '') {
            return Payment::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->where('method', $method)
                ->where('reference', $reference)
                ->where('status', 'pending')
                ->orderByDesc('id')
                ->first();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    protected function mismatchReason(Payment $payment, array $parsed, ?string $transactionId): ?string
    {
        $reasons = [];

        $amount = $parsed['amount'] ?? null;

        if ($amount === null) {
            $reasons[] = 'callback amount is missing';
        } elseif (abs((float) $amount - (float) $payment->amount) > 0.01) {
            $reasons[] = 'callback amount '.number_format((float) $amount, 2).' does not match the payment amount '.number_format((float) $payment->amount, 2);
        }

        $invoice = Invoice::withoutGlobalScopes()->find($payment->invoice_id);

        $currency = isset($parsed['currency']) && $parsed['currency'] !== null ? strtoupper((string) $parsed['currency']) : null;

        if ($currency !== null && $invoice && $currency !== strtoupper((string) ($invoice->currency ?: 'ETB'))) {
            $reasons[] = "callback currency {$currency} does not match the invoice currency";
        }

        $invoiceNumber = isset($parsed['invoice_number']) && $parsed['invoice_number'] !== null ? (string) $parsed['invoice_number'] : null;

        if ($invoiceNumber !== null && $invoiceNumber !== '' && $invoice && $invoiceNumber !== $invoice->invoice_number) {
            $reasons[] = 'callback invoice number does not match the payment invoice';
        }

        $reference = isset($parsed['reference']) && $parsed['reference'] !== null ? (string) $parsed['reference'] : null;

        if ($reference !== null && $reference !== '' && $payment->reference !== null && $reference !== $payment->reference) {
            $reasons[] = 'callback reference does not match the payment reference';
        }

        if ($payment->provider_transaction_id !== null && $transactionId !== null && $payment->provider_transaction_id !== $transactionId) {
            $reasons[] = 'callback transaction id does not match the reference already stored on the payment';
        }

        return $reasons === [] ? null : 'Callback quarantined: '.implode('; ', $reasons).'.';
    }

    /**
     * @return array{http_status: int, payload: array<string, mixed>}
     */
    protected function quarantine(PaymentWebhook $webhook, string $reason): array
    {
        $webhook->update([
            'processed' => false,
            'error' => $reason,
        ]);

        return [
            'http_status' => 202,
            'payload' => [
                'message' => $reason,
                'data' => [
                    'webhook_id' => $webhook->id,
                    'processed' => false,
                    'quarantined' => true,
                ],
            ],
        ];
    }
}
