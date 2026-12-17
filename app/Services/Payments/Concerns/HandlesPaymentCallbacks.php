<?php

namespace App\Services\Payments\Concerns;

trait HandlesPaymentCallbacks
{
    /**
     * Verify the shared-secret HMAC signature used by the generic/sandbox adapters.
     *
     * Provider-specific signature schemes can be overridden in a concrete adapter once
     * official provider documentation is available.
     *
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $config
     */
    protected function verifyHmacSignature(array $headers, string $rawBody, array $config): bool
    {
        $secret = (string) ($config['webhook_secret'] ?? '');

        if ($secret === '') {
            return false;
        }

        $signature = $this->headerValue($headers, 'X-IEMS-Signature')
            ?? $this->headerValue($headers, 'X-Signature');

        if (! is_string($signature) || $signature === '') {
            return false;
        }

        $signature = preg_replace('/^sha256=/i', '', trim($signature)) ?? '';

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    protected function headerValue(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            if (strcasecmp((string) $key, $name) !== 0) {
                continue;
            }

            if (is_array($value)) {
                $first = reset($value);

                return is_string($first) ? $first : (is_scalar($first) ? (string) $first : null);
            }

            return is_scalar($value) ? (string) $value : null;
        }

        return null;
    }

    /**
     * Normalize the generic callback payload used by fixtures and adapter contracts.
     *
     * @return array<string, mixed>
     */
    protected function parseGenericCallback(string $rawBody): array
    {
        $data = json_decode($rawBody, true);

        if (! is_array($data)) {
            return [
                'status' => 'invalid',
                'error' => 'Callback body is not valid JSON.',
            ];
        }

        $transactionId = $data['provider_transaction_id']
            ?? $data['transaction_id']
            ?? $data['tx_ref']
            ?? $data['payment_id']
            ?? null;

        $status = strtolower(trim((string) ($data['status'] ?? '')));

        $normalizedStatus = match ($status) {
            'completed', 'complete', 'success', 'successful', 'paid', 'confirmed' => 'confirmed',
            'failed', 'failure', 'cancelled', 'canceled', 'declined', 'rejected' => 'failed',
            'pending', 'processing', 'initiated', 'queued' => 'pending',
            default => $status !== '' ? $status : 'unknown',
        };

        return [
            'status' => $normalizedStatus,
            'provider_status' => $status,
            'provider_transaction_id' => $transactionId !== null && $transactionId !== '' ? (string) $transactionId : null,
            'amount' => isset($data['amount']) && is_numeric($data['amount']) ? (float) $data['amount'] : null,
            'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            'invoice_number' => isset($data['invoice_number']) ? (string) $data['invoice_number'] : null,
            'reference' => isset($data['reference']) ? (string) $data['reference'] : null,
            'payer_phone' => isset($data['payer_phone']) ? (string) $data['payer_phone'] : (isset($data['phone']) ? (string) $data['phone'] : null),
            'school_id' => isset($data['school_id']) && is_numeric($data['school_id']) ? (int) $data['school_id'] : null,
            'school_code' => isset($data['school_code']) ? (string) $data['school_code'] : null,
            'merchant_id' => isset($data['merchant_id']) ? (string) $data['merchant_id'] : null,
            'error' => isset($data['error']) ? (string) $data['error'] : null,
            'raw' => $data,
        ];
    }
}
