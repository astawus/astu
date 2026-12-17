<?php

namespace App\Services\Sms;

use App\Models\NotificationOutbox;
use App\Models\SmsLog;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

class SmsWebhookService
{
    public function __construct(protected SmsManager $manager) {}

    /**
     * Process a provider delivery-receipt callback.
     *
     * Only a signed callback for a message in "accepted" or "sandbox_accepted"
     * moves that message to "delivered". Every other outcome is logged and left
     * untouched so a late or failed receipt never regresses a delivery status.
     *
     * @param  array<string, mixed>  $headers
     * @return array{http_status: int, payload: array<string, mixed>}
     */
    public function handle(string $providerSegment, array $headers, string $rawBody): array
    {
        $data = json_decode($rawBody, true);
        $data = is_array($data) ? $data : [];

        $schoolId = isset($data['school_id']) && is_numeric($data['school_id']) ? (int) $data['school_id'] : null;
        $schoolCode = isset($data['school_code']) && is_string($data['school_code']) ? $data['school_code'] : null;

        $integration = $this->manager->callbackIntegrationFor($providerSegment, $schoolId, $schoolCode);

        if (! $integration) {
            $this->logInbound(
                provider: $providerSegment,
                status: 'rejected',
                error: 'Unknown or ambiguous SMS integration for this callback URL.',
                requestPayload: ['provider' => $providerSegment],
                responseBody: $rawBody,
            );

            return [
                'http_status' => 404,
                'payload' => ['message' => 'Unknown or ambiguous SMS integration for this callback.'],
            ];
        }

        $adapter = $this->manager->callbackAdapterForIntegration($integration);

        if (! $adapter) {
            $this->logInbound(
                provider: $integration->provider,
                schoolId: $integration->school_id,
                status: 'rejected',
                error: 'The SMS integration has no callback adapter configured (missing webhook secret or unsupported mode).',
                responseBody: $rawBody,
            );

            return [
                'http_status' => 422,
                'payload' => ['message' => 'This SMS integration is not configured to accept delivery callbacks.'],
            ];
        }

        $config = $integration->config ?? [];

        if (! $adapter->verifyCallbackSignature($headers, $rawBody, $config)) {
            $this->logInbound(
                provider: $adapter->name(),
                schoolId: $integration->school_id,
                status: 'invalid_signature',
                error: 'The callback signature is missing or invalid.',
                responseBody: $rawBody,
            );

            return [
                'http_status' => 400,
                'payload' => ['message' => 'Invalid callback signature.'],
            ];
        }

        $parsed = $adapter->parseCallback($headers, $rawBody, $config);
        $status = (string) ($parsed['status'] ?? 'unknown');

        if ($status === 'invalid') {
            $this->logInbound(
                provider: $adapter->name(),
                schoolId: $integration->school_id,
                status: 'rejected',
                error: $parsed['error'] ?? 'Invalid callback payload.',
                requestPayload: $parsed,
                responseBody: $rawBody,
            );

            return [
                'http_status' => 422,
                'payload' => ['message' => $parsed['error'] ?? 'Invalid callback payload.'],
            ];
        }

        $providerMessageId = $parsed['provider_message_id'] ?? null;

        if (! $providerMessageId) {
            $this->logInbound(
                provider: $adapter->name(),
                schoolId: $integration->school_id,
                status: 'rejected',
                error: 'The callback did not include a provider message id.',
                requestPayload: $parsed,
                responseBody: $rawBody,
            );

            return [
                'http_status' => 422,
                'payload' => ['message' => 'The callback did not include a provider message id.'],
            ];
        }

        $outbox = NotificationOutbox::withoutGlobalScopes()
            ->where('school_id', $integration->school_id)
            ->where('provider_message_id', $providerMessageId)
            ->whereIn('provider', array_values(array_unique([$adapter->name(), $integration->provider])))
            ->first();

        if (! $outbox) {
            $this->logInbound(
                provider: $adapter->name(),
                schoolId: $integration->school_id,
                status: 'unmatched',
                error: "No outbox message matches provider message id {$providerMessageId}.",
                phone: $parsed['phone'] ?? null,
                requestPayload: $parsed,
                responseBody: $rawBody,
            );

            return [
                'http_status' => 404,
                'payload' => ['message' => 'No matching SMS outbox message was found for this callback.'],
            ];
        }

        $result = DB::transaction(function () use ($outbox, $parsed, $status, $adapter, $integration, $rawBody) {
            $outbox = NotificationOutbox::withoutGlobalScopes()->lockForUpdate()->findOrFail($outbox->id);

            if ($status === 'delivered') {
                if (in_array($outbox->status, [NotificationOutbox::STATUS_ACCEPTED, NotificationOutbox::STATUS_SANDBOX_ACCEPTED], true) && $outbox->delivered_at === null) {
                    $outbox->update([
                        'status' => NotificationOutbox::STATUS_DELIVERED,
                        'delivered_at' => now(),
                        'last_error' => null,
                    ]);

                    $log = $this->logInbound(
                        provider: $adapter->name(),
                        schoolId: $integration->school_id,
                        outboxId: $outbox->id,
                        status: 'delivered',
                        phone: $parsed['phone'] ?? $outbox->recipient_phone,
                        body: $outbox->body,
                        requestPayload: $parsed,
                        responseBody: $rawBody,
                    );

                    Audit::log(
                        'sms.delivery_confirmed',
                        $outbox,
                        "Delivery confirmed for outbox message #{$outbox->id} via signed callback",
                        ['status' => 'accepted'],
                        ['status' => NotificationOutbox::STATUS_DELIVERED],
                        (int) $integration->school_id,
                    );

                    return [
                        'http_status' => 200,
                        'payload' => [
                            'message' => 'Delivery confirmed.',
                            'data' => [
                                'outbox_id' => $outbox->id,
                                'status' => NotificationOutbox::STATUS_DELIVERED,
                                'applied' => true,
                                'log_id' => $log?->id,
                            ],
                        ],
                    ];
                }

                $this->logInbound(
                    provider: $adapter->name(),
                    schoolId: $integration->school_id,
                    outboxId: $outbox->id,
                    status: 'duplicate',
                    error: "Delivery callback ignored because the message is already {$outbox->status}.",
                    phone: $parsed['phone'] ?? $outbox->recipient_phone,
                    body: $outbox->body,
                    requestPayload: $parsed,
                    responseBody: $rawBody,
                );

                return [
                    'http_status' => 200,
                    'payload' => [
                        'message' => 'Callback already applied; no change made.',
                        'data' => [
                            'outbox_id' => $outbox->id,
                            'status' => $outbox->status,
                            'applied' => false,
                        ],
                    ],
                ];
            }

            $reason = $status === 'failed'
                ? 'Provider reported a failed delivery; the failure receipt was logged but the message status was not changed automatically.'
                : "Callback status '{$status}' is not actionable; receipt logged without changing the message.";

            $this->logInbound(
                provider: $adapter->name(),
                schoolId: $integration->school_id,
                outboxId: $outbox->id,
                status: 'ignored',
                error: $reason,
                phone: $parsed['phone'] ?? $outbox->recipient_phone,
                body: $outbox->body,
                requestPayload: $parsed,
                responseBody: $rawBody,
            );

            return [
                'http_status' => 200,
                'payload' => [
                    'message' => $reason,
                    'data' => [
                        'outbox_id' => $outbox->id,
                        'status' => $outbox->status,
                        'applied' => false,
                    ],
                ],
            ];
        });

        return $result;
    }

    /**
     * @param  array<string, mixed>  $requestPayload
     */
    protected function logInbound(
        string $provider,
        string $status,
        ?string $error = null,
        ?int $schoolId = null,
        ?int $outboxId = null,
        ?string $phone = null,
        ?string $body = null,
        array $requestPayload = [],
        ?string $responseBody = null,
    ): SmsLog {
        return SmsLog::query()->create([
            'notification_outbox_id' => $outboxId,
            'school_id' => $schoolId,
            'provider' => $provider,
            'direction' => 'inbound',
            'phone' => $phone ?? '',
            'body' => $body ?? '',
            'status' => $status,
            'http_status' => null,
            'request_payload' => $requestPayload ?: null,
            'response_body' => $responseBody,
            'error' => $error,
        ]);
    }
}
