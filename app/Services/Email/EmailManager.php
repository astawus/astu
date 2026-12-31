<?php

namespace App\Services\Email;

use App\Mail\SchoolNotificationMail;
use App\Models\EmailLog;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class EmailManager
{
    /**
     * Describe why the configured mail transport cannot deliver email, or null when it is ready.
     */
    public function unconfiguredReason(): ?string
    {
        $mailer = (string) config('mail.default', 'log');

        if (in_array($mailer, ['log', 'array'], true)) {
            return 'The mail transport is not configured for delivery (current mailer: '.$mailer.'). Configure SMTP or another real transport in .env before emails can be sent.';
        }

        if ($mailer === 'smtp') {
            $host = trim((string) config('mail.mailers.smtp.host', ''));

            if ($host === '') {
                return 'The SMTP host is not configured. Set MAIL_HOST in .env.';
            }

            $username = trim((string) config('mail.mailers.smtp.username', ''));
            $password = trim((string) config('mail.mailers.smtp.password', ''));

            if ($username !== '' && $password === '') {
                return 'SMTP authentication is incomplete: MAIL_USERNAME is set but MAIL_PASSWORD is empty.';
            }
        }

        if (trim((string) config('mail.from.address', '')) === '') {
            return 'The sender address (MAIL_FROM_ADDRESS) is not configured.';
        }

        return null;
    }

    public function configured(): bool
    {
        return $this->unconfiguredReason() === null;
    }

    public function send(
        EmailLog $log,
        string $body,
        ?string $schoolName = null,
        ?string $attachmentPath = null,
        ?string $attachmentName = null,
        ?string $attachmentMime = null,
    ): void {
        if ($attachmentPath !== null && $attachmentPath !== '' && ! is_file($attachmentPath)) {
            throw new RuntimeException("Email attachment not found: {$attachmentPath}");
        }

        Mail::to($log->to_email)->send(
            new SchoolNotificationMail(
                $log->subject ?: 'School notification',
                $body,
                $schoolName,
                $attachmentPath !== '' ? $attachmentPath : null,
                $attachmentName,
                $attachmentMime,
            ),
        );
    }
}
