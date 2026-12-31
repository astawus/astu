<?php

namespace App\Jobs;

use App\Models\EmailLog;
use App\Services\Email\EmailManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendEmailJob implements ShouldQueue
{
    use Queueable;

    public const MAX_ATTEMPTS = 3;

    public int $tries = self::MAX_ATTEMPTS;

    public int $timeout = 60;

    public function __construct(
        public int $logId,
        public string $body,
        public ?string $schoolName = null,
        public int $attemptNumber = 1,
        public ?string $attachmentPath = null,
        public ?string $attachmentName = null,
        public ?string $attachmentMime = null,
    ) {}

    public function handle(EmailManager $manager): void
    {
        $log = EmailLog::query()->find($this->logId);

        if (! $log || in_array($log->status, [
            EmailLog::STATUS_SENT,
            EmailLog::STATUS_FAILED,
            EmailLog::STATUS_UNCONFIGURED,
        ], true)) {
            return;
        }

        $reason = $manager->unconfiguredReason();

        if ($reason !== null) {
            $log->update([
                'status' => EmailLog::STATUS_UNCONFIGURED,
                'error' => $reason,
            ]);

            return;
        }

        $log->update([
            'status' => EmailLog::STATUS_SENDING,
            'error' => null,
        ]);

        try {
            $manager->send(
                $log,
                $this->body,
                $this->schoolName,
                $this->attachmentPath,
                $this->attachmentName,
                $this->attachmentMime,
            );
        } catch (Throwable $exception) {
            $this->handleFailure($log, $exception->getMessage() ?: 'The email could not be sent.');

            return;
        }

        $log->update([
            'status' => EmailLog::STATUS_SENT,
            'error' => null,
        ]);
    }

    protected function handleFailure(EmailLog $log, string $error): void
    {
        $canRetry = $this->attemptNumber < self::MAX_ATTEMPTS;

        $log->update([
            'status' => $canRetry ? EmailLog::STATUS_QUEUED : EmailLog::STATUS_FAILED,
            'error' => $error,
        ]);

        if ($canRetry) {
            $delay = now()->addMinutes($this->attemptNumber * 5);

            self::dispatch(
                $this->logId,
                $this->body,
                $this->schoolName,
                $this->attemptNumber + 1,
                $this->attachmentPath,
                $this->attachmentName,
                $this->attachmentMime,
            )->delay($delay);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $log = EmailLog::query()->find($this->logId);

        if (! $log) {
            return;
        }

        $log->update([
            'status' => EmailLog::STATUS_FAILED,
            'error' => $exception?->getMessage() ?? 'The email job failed unexpectedly.',
        ]);
    }
}
