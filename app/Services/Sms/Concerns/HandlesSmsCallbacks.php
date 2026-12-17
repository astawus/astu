<?php

namespace App\Services\Sms\Concerns;

trait HandlesSmsCallbacks
{
    /**
     * Verify the shared-secret HMAC signature used by the generic/sandbox adapters.
     *
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $config
     */
    public function verifyCallbackSignature(array $headers, string $rawBody, array $config): bool
    {
        $secret = (string) ($config['webhook_secret'] ?? '');

        if ($secret === '') {
            return false;
        }

        $signature = $this->callbackHeader($headers, 'X-IEMS-Signature')
            ?? $this->callbackHeader($headers, 'X-Signature');

        if (! is_string($signature) || $signature === '') {
            return false;
        }

        $signature = preg_replace('/^sha256=/i', '', trim($signature)) ?? '';

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    /**
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $config
     * @return array{status: string, provider_status: string, provider_message_id: ?string, phone: ?string, school_id: ?int, school_code: ?string, error: ?string}
     */
    public function parseCallback(array $headers, string $rawBody, array $config): array
    {
        $data = json_decode($rawBody, true);

        if (! is_array($data)) {
            return [
                'status' => 'invalid',
                'provider_status' => '',
                'provider_message_id' => null,
                'phone' => null,
                'school_id' => null,
                'school_code' => null,
                'error' => 'Callback body is not valid JSON.',
            ];
        }

        $messageId = $data['provider_message_id']
            ?? $data['message_id']
            ?? $data['id']
            ?? data_get($data, 'data.message_id')
            ?? data_get($data, 'data.id');

        $rawStatus = strtolower(trim((string) ($data['status'] ?? '')));

        $normalized = match ($rawStatus) {
            'delivered', 'delivery_success', 'success', 'completed', 'complete' => 'delivered',
            'failed', 'undelivered', 'rejected', 'error', 'expired' => 'failed',
            'accepted', 'queued', 'sent', 'submitted', 'pending', 'processing' => 'accepted',
            default => 'unknown',
        };

        $schoolId = $data['school_id'] ?? data_get($data, 'metadata.school_id');

        return [
            'status' => $normalized,
            'provider_status' => $rawStatus,
            'provider_message_id' => $messageId !== null && $messageId !== '' ? (string) $messageId : null,
            'phone' => isset($data['phone']) ? (string) $data['phone'] : (isset($data['to']) ? (string) $data['to'] : null),
            'school_id' => is_numeric($schoolId) ? (int) $schoolId : null,
            'school_code' => isset($data['school_code']) ? (string) $data['school_code'] : null,
            'error' => isset($data['error']) ? (string) $data['error'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    protected function callbackHeader(array $headers, string $name): ?string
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
}
