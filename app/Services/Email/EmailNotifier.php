<?php

namespace App\Services\Email;

use App\Jobs\SendEmailJob;
use App\Models\EmailLog;
use App\Models\NotificationTemplate;
use App\Models\School;

class EmailNotifier
{
    /**
     * Record a queued email and dispatch the delivery job.
     *
     * The log starts as "queued"; the job decides the honest outcome (sent, unconfigured
     * or failed after retries). Nothing is ever marked sent without the mailer succeeding.
     */
    public function queue(School $school, string $toEmail, string $subject, string $body): EmailLog
    {
        return $this->dispatchEmail($school, $toEmail, $subject, $body);
    }

    /**
     * Record and queue an email with one local file attachment (for example a scheduled report snapshot).
     */
    public function queueWithAttachment(
        School $school,
        string $toEmail,
        string $subject,
        string $body,
        string $attachmentPath,
        ?string $attachmentName = null,
        ?string $attachmentMime = null,
    ): EmailLog {
        return $this->dispatchEmail(
            $school,
            $toEmail,
            $subject,
            $body,
            trim($attachmentPath),
            $attachmentName !== null && trim($attachmentName) !== '' ? trim($attachmentName) : null,
            $attachmentMime !== null && trim($attachmentMime) !== '' ? trim($attachmentMime) : null,
        );
    }

    /**
     * Create the email log row and dispatch the delivery job.
     */
    protected function dispatchEmail(
        School $school,
        string $toEmail,
        string $subject,
        string $body,
        ?string $attachmentPath = null,
        ?string $attachmentName = null,
        ?string $attachmentMime = null,
    ): EmailLog {
        $log = EmailLog::query()->create([
            'school_id' => $school->id,
            'to_email' => trim($toEmail),
            'subject' => trim($subject),
            'status' => EmailLog::STATUS_QUEUED,
        ]);

        SendEmailJob::dispatch($log->id, $body, $school->name, 1, $attachmentPath, $attachmentName, $attachmentMime);

        return $log;
    }

    /**
     * Render a school-scoped active email template and queue it.
     *
     * @param  array<string, string|int|float|null>  $placeholders
     */
    public function queueTemplate(School $school, string $slug, string $toEmail, array $placeholders = []): ?EmailLog
    {
        $template = NotificationTemplate::query()
            ->where('school_id', $school->id)
            ->where('slug', $slug)
            ->where('channel', 'email')
            ->where('is_active', true)
            ->first();

        if (! $template) {
            return null;
        }

        $subject = $this->render($template->subject ?: $template->name, $placeholders);

        return $this->queue(
            $school,
            $toEmail,
            $subject,
            $this->render($template->body, $placeholders),
        );
    }

    /**
     * Replace {placeholder} tokens in a template body.
     *
     * @param  array<string, string|int|float|null>  $placeholders
     */
    public function render(string $template, array $placeholders): string
    {
        $replacements = [];

        foreach ($placeholders as $key => $value) {
            $replacements['{'.$key.'}'] = (string) $value;
        }

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }
}
