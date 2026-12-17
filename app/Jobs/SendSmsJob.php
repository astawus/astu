<?php

namespace App\Jobs;

use App\Models\NotificationOutbox;
use App\Models\SmsLog;
use App\Services\Sms\SmsManager;
use App\Services\Sms\SmsResult;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendSmsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $outboxId) {}

    public function handle(SmsManager $manager): void
    {
        $message = NotificationOutbox::withoutGlobalScopes()->find($this->outboxId);

        if (! $message || in_array($message->status, [
            NotificationOutbox::STATUS_DELIVERED,
            NotificationOutbox::STATUS_CANCELLED,
            NotificationOutbox::STATUS_ACCEPTED,
            NotificationOutbox::STATUS_SANDBOX_ACCEPTED,
        ], true)) {
            return;
        }

        if ($message->available_at && $message->available_at->isFuture()) {
            return;
        }

        $message->update([
            'status' => NotificationOutbox::STATUS_PROCESSING,
            'attempts' => $message->attempts + 1,
        ]);

        $provider = $manager->providerFor($message->school_id);

        if (! $provider) {
            $reason = $manager->unconfiguredReason($message->school_id);

            $message->update([
                'status' => NotificationOutbox::STATUS_PENDING_CONFIGURATION,
                'last_error' => $reason,
                'provider' => null,
            ]);

            SmsLog::query()->create([
                'notification_outbox_id' => $message->id,
                'school_id' => $message->school_id,
                'provider' => 'none',
                'direction' => 'outbound',
                'phone' => $message->recipient_phone,
                'body' => $message->body,
                'status' => NotificationOutbox::STATUS_PENDING_CONFIGURATION,
                'error' => $reason,
            ]);

            return;
        }

        $result = $provider->send($message->recipient_phone, $message->body);

        $this->record($message, $provider->name(), $result);

        if (in_array($result->status, ['accepted', 'sandbox_accepted'], true)) {
            $message->update([
                'status' => $result->status === 'sandbox_accepted'
                    ? NotificationOutbox::STATUS_SANDBOX_ACCEPTED
                    : NotificationOutbox::STATUS_ACCEPTED,
                'provider' => $provider->name(),
                'provider_message_id' => $result->providerMessageId,
                'submitted_at' => now(),
                'last_error' => null,
            ]);

            return;
        }

        $this->handleFailure($message, $result->error ?? 'The SMS gateway rejected the message.');
    }

    protected function record(NotificationOutbox $message, string $providerName, SmsResult $result): void
    {
        SmsLog::query()->create([
            'notification_outbox_id' => $message->id,
            'school_id' => $message->school_id,
            'provider' => $providerName,
            'direction' => 'outbound',
            'phone' => $message->recipient_phone,
            'body' => $message->body,
            'status' => $result->status,
            'http_status' => $result->httpStatus,
            'request_payload' => ['to' => $message->recipient_phone, 'message' => $message->body],
            'response_body' => $result->responseBody,
            'error' => $result->error,
        ]);
    }

    protected function handleFailure(NotificationOutbox $message, string $error): void
    {
        $canRetry = $message->attempts < $message->max_attempts;

        $message->update([
            'status' => $canRetry ? NotificationOutbox::STATUS_QUEUED : NotificationOutbox::STATUS_FAILED,
            'last_error' => $error,
            'available_at' => $canRetry ? now()->addMinutes($message->attempts * 5) : null,
        ]);

        if ($canRetry) {
            self::dispatch($message->id)->delay(now()->addMinutes($message->attempts * 5));
        }
    }

    public function failed(?Throwable $exception): void
    {
        $message = NotificationOutbox::withoutGlobalScopes()->find($this->outboxId);

        if (! $message) {
            return;
        }

        DB::transaction(function () use ($message, $exception) {
            $message->update([
                'status' => NotificationOutbox::STATUS_FAILED,
                'last_error' => $exception?->getMessage() ?? 'The SMS job failed unexpectedly.',
            ]);
        });
    }
}
