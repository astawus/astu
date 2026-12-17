<?php

namespace App\Services\Sms;

use App\Models\NotificationOutbox;
use App\Models\School;
use Illuminate\Validation\ValidationException;

/**
 * Reads per-school bulk SMS campaign controls and enforces them before queueing.
 */
class SmsCampaignLimits
{
    public const DEFAULT_MAX_RECIPIENTS = 2000;

    public const DEFAULT_DAILY_LIMIT = 5000;

    /**
     * @return array{enabled: bool, max_recipients: int, daily_limit: int, queued_today: int, remaining_today: int}
     */
    public function limitsForSchool(School $school): array
    {
        $enabled = filter_var($school->setting('sms_campaigns_enabled', true), FILTER_VALIDATE_BOOLEAN);
        $maxRecipients = (int) $school->setting('sms_campaign_max_recipients', self::DEFAULT_MAX_RECIPIENTS);
        $dailyLimit = (int) $school->setting('sms_campaign_daily_limit', self::DEFAULT_DAILY_LIMIT);

        if ($maxRecipients < 1) {
            $maxRecipients = self::DEFAULT_MAX_RECIPIENTS;
        }

        if ($dailyLimit < 1) {
            $dailyLimit = self::DEFAULT_DAILY_LIMIT;
        }

        $queuedToday = $this->queuedToday($school->id);

        return [
            'enabled' => $enabled,
            'max_recipients' => $maxRecipients,
            'daily_limit' => $dailyLimit,
            'queued_today' => $queuedToday,
            'remaining_today' => max(0, $dailyLimit - $queuedToday),
        ];
    }

    /**
     * Count campaign recipient messages queued for this school in the current calendar day.
     */
    public function queuedToday(int $schoolId): int
    {
        $startOfDay = now()->startOfDay();

        return NotificationOutbox::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('event_type', 'sms.campaign')
            ->where('created_at', '>=', $startOfDay)
            ->where('created_at', '<', $startOfDay->copy()->addDay())
            ->count();
    }

    /**
     * Return the first limit that blocks queueing this recipient count, if any.
     *
     * @return array{code: string, message: string}|null
     */
    public function blocker(School $school, int $recipientCount, bool $checkDaily = true): ?array
    {
        $limits = $this->limitsForSchool($school);

        if (! $limits['enabled']) {
            return [
                'code' => 'disabled',
                'message' => 'Bulk SMS campaigns are disabled for this school. Enable them in Settings before queueing a campaign.',
            ];
        }

        if ($recipientCount > $limits['max_recipients']) {
            return [
                'code' => 'max_recipients',
                'message' => "This campaign has {$recipientCount} recipient(s), exceeding the school limit of {$limits['max_recipients']} recipient(s) per campaign.",
            ];
        }

        if ($checkDaily && $recipientCount > $limits['remaining_today']) {
            return [
                'code' => 'daily_limit',
                'message' => "Daily bulk SMS limit reached for this school: {$limits['queued_today']} of {$limits['daily_limit']} campaign recipient message(s) already queued today, leaving {$limits['remaining_today']}. This campaign needs {$recipientCount}. Raise the limit in Settings or try again tomorrow.",
            ];
        }

        return null;
    }

    public function assertCanSchedule(School $school, int $recipientCount): void
    {
        $this->assertNoBlocker($school, $recipientCount, false);
    }

    public function assertCanQueue(School $school, int $recipientCount): void
    {
        $this->assertNoBlocker($school, $recipientCount, true);
    }

    protected function assertNoBlocker(School $school, int $recipientCount, bool $checkDaily): void
    {
        $blocker = $this->blocker($school, $recipientCount, $checkDaily);

        if ($blocker !== null) {
            throw ValidationException::withMessages([
                'campaign' => $blocker['message'],
            ]);
        }
    }
}
