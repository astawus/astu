<?php

namespace App\Services\Sms;

interface SmsProvider
{
    /**
     * Submit a single SMS to the provider.
     */
    public function send(string $to, string $message): SmsResult;

    /**
     * Submit several SMS messages in one batch.
     *
     * @param  array<int, array{to: string, message: string}>  $messages
     * @return array<int, SmsResult>
     */
    public function sendBulk(array $messages): array;

    public function name(): string;

    /**
     * Verify a delivery-receipt callback signature against the stored webhook secret.
     *
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $config
     */
    public function verifyCallbackSignature(array $headers, string $rawBody, array $config): bool;

    /**
     * Parse a delivery-receipt callback payload.
     *
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function parseCallback(array $headers, string $rawBody, array $config): array;
}
