<?php

namespace App\Services\Sms;

use App\Jobs\SendSmsCampaignJob;
use App\Models\NotificationOutbox;
use App\Models\School;
use App\Models\SmsCampaign;
use App\Models\SmsLog;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SmsCampaignService
{
    public function __construct(
        protected SmsAudienceResolver $resolver,
        protected SmsSegmentCalculator $calculator,
        protected SmsManager $manager,
        protected SmsCampaignLimits $limits,
    ) {}

    /**
     * Resolve and preview campaign recipients without sending anything.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function preview(int $schoolId, string $audience, array $filters = [], ?string $message = null, int $limit = 100): array
    {
        $resolved = $this->resolver->resolve($schoolId, $audience, $filters);
        $recipients = $resolved['recipients'];
        $total = count($recipients);

        return [
            'audience' => $audience,
            'audience_label' => SmsAudienceResolver::AUDIENCES[$audience] ?? $audience,
            'total' => $total,
            'recipients' => array_slice($recipients, 0, $limit),
            'truncated' => $total > $limit,
            'duplicates_skipped' => $resolved['duplicates_skipped'],
            'missing_phone' => $resolved['missing_phone'],
            'invalid_phone' => $resolved['invalid_phone'],
            'filters' => $resolved['filters'],
            'analysis' => $message !== null ? $this->calculator->analyze($message) : null,
        ];
    }

    /**
     * Create a draft or scheduled campaign, or queue and dispatch it immediately.
     *
     * @param  array{name: string, body: string, audience: string, filters: array<string, mixed>}  $data
     */
    public function createCampaign(
        School $school,
        User $user,
        array $data,
        bool $sendNow,
        ?CarbonInterface $scheduledAt = null,
    ): SmsCampaign {
        $scheduled = $scheduledAt !== null;

        if ($scheduled && ! $scheduledAt->isFuture()) {
            throw ValidationException::withMessages([
                'scheduled_at' => 'Choose a scheduled date and time in the future.',
            ]);
        }

        $filters = $this->resolver->normaliseFilters($data['filters'] ?? []);
        $resolved = $this->resolver->resolve($school->id, $data['audience'], $filters);
        $filters = $resolved['filters'];

        if (($sendNow || $scheduled) && $resolved['total'] === 0) {
            throw ValidationException::withMessages([
                'audience' => 'No recipients match the selected audience and filters. Adjust the filters or save the campaign as a draft.',
            ]);
        }

        if ($scheduled) {
            $this->limits->assertCanSchedule($school, $resolved['total']);
        } elseif ($sendNow) {
            $this->limits->assertCanQueue($school, $resolved['total']);
        }

        $campaign = DB::transaction(function () use ($school, $user, $data, $filters, $resolved, $sendNow, $scheduled, $scheduledAt) {
            $campaign = SmsCampaign::query()->create([
                'school_id' => $school->id,
                'name' => $data['name'],
                'body' => $data['body'],
                'audience' => $data['audience'],
                'filters' => $filters,
                'status' => $scheduled ? SmsCampaign::STATUS_SCHEDULED : SmsCampaign::STATUS_DRAFT,
                'scheduled_at' => $scheduled ? $scheduledAt : null,
                'recipient_count' => $resolved['total'],
                'created_by' => $user->id,
            ]);

            if ($sendNow && ! $scheduled) {
                $this->queueRecipients($campaign, $resolved['recipients']);
                $campaign->update([
                    'status' => SmsCampaign::STATUS_QUEUED,
                    'dispatched_at' => now(),
                ]);

                Audit::log(
                    'sms.campaign_queued',
                    $campaign,
                    "SMS campaign {$campaign->name} queued for {$resolved['total']} recipient(s)",
                    [],
                    ['recipients' => $resolved['total'], 'audience' => $campaign->audience],
                    $school->id,
                );
            } elseif ($scheduled) {
                Audit::log(
                    'sms.campaign_scheduled',
                    $campaign,
                    "SMS campaign {$campaign->name} scheduled for {$scheduledAt->toDateTimeString()} UTC for {$resolved['total']} recipient(s)",
                    [],
                    [
                        'recipients' => $resolved['total'],
                        'audience' => $campaign->audience,
                        'scheduled_at' => $scheduledAt->toIso8601String(),
                    ],
                    $school->id,
                );
            } else {
                Audit::log(
                    'sms.campaign_drafted',
                    $campaign,
                    "SMS campaign draft {$campaign->name} saved with {$resolved['total']} matching recipient(s)",
                    [],
                    ['recipients' => $resolved['total'], 'audience' => $campaign->audience],
                    $school->id,
                );
            }

            return $campaign->fresh();
        });

        if ($sendNow && ! $scheduled) {
            SendSmsCampaignJob::dispatch($campaign->id);
        }

        return $campaign->fresh();
    }

    /**
     * Re-resolve stored filters for a draft or scheduled campaign and queue it immediately.
     */
    public function dispatchCampaign(SmsCampaign $campaign): SmsCampaign
    {
        if (! in_array($campaign->status, [SmsCampaign::STATUS_DRAFT, SmsCampaign::STATUS_SCHEDULED], true)) {
            throw ValidationException::withMessages([
                'campaign' => 'Only draft or scheduled campaigns can be dispatched.',
            ]);
        }

        $school = School::query()->find($campaign->school_id);

        if (! $school) {
            throw ValidationException::withMessages([
                'campaign' => 'The school for this campaign no longer exists.',
            ]);
        }

        $resolved = $this->resolver->resolve((int) $campaign->school_id, $campaign->audience, $campaign->filters ?? []);

        if ($resolved['total'] === 0) {
            throw ValidationException::withMessages([
                'campaign' => 'No recipients match the saved audience and filters for this campaign.',
            ]);
        }

        $this->limits->assertCanQueue($school, $resolved['total']);

        return $this->queueResolvedCampaign($campaign, $school, $resolved);
    }

    /**
     * Dispatch a due scheduled campaign, deferring temporary blockers and failing permanent ones.
     *
     * @return array{result: string, message: string}
     */
    public function dispatchScheduledCampaign(SmsCampaign $campaign): array
    {
        if ($campaign->status !== SmsCampaign::STATUS_SCHEDULED) {
            return ['result' => 'skipped', 'message' => 'Campaign is no longer scheduled.'];
        }

        if (! $campaign->scheduled_at || $campaign->scheduled_at->isFuture()) {
            return ['result' => 'skipped', 'message' => 'Campaign is not due yet.'];
        }

        $school = School::query()->find($campaign->school_id);

        if (! $school) {
            $error = 'The school for this scheduled campaign no longer exists.';
            $this->markFailed((int) $campaign->id, $error);

            return ['result' => 'failed', 'message' => $error];
        }

        $resolved = $this->resolver->resolve((int) $campaign->school_id, $campaign->audience, $campaign->filters ?? []);

        if ($resolved['total'] === 0) {
            $error = 'No recipients match the saved audience and filters for this scheduled campaign.';
            $this->markFailed((int) $campaign->id, $error);

            return ['result' => 'failed', 'message' => $error];
        }

        $blocker = $this->limits->blocker($school, $resolved['total'], true);

        if ($blocker !== null) {
            if (in_array($blocker['code'], ['disabled', 'daily_limit'], true)) {
                return ['result' => 'deferred', 'message' => $blocker['message']];
            }

            $this->markFailed((int) $campaign->id, $blocker['message']);

            return ['result' => 'failed', 'message' => $blocker['message']];
        }

        $this->queueResolvedCampaign($campaign, $school, $resolved);

        return ['result' => 'queued', 'message' => "Queued for {$resolved['total']} recipient(s)."];
    }

    /**
     * @param  array<string, mixed>  $resolved
     */
    protected function queueResolvedCampaign(SmsCampaign $campaign, School $school, array $resolved): SmsCampaign
    {
        $fromScheduled = $campaign->status === SmsCampaign::STATUS_SCHEDULED;

        DB::transaction(function () use ($campaign, $school, $resolved, $fromScheduled) {
            $this->queueRecipients($campaign, $resolved['recipients']);

            $campaign->update([
                'filters' => $resolved['filters'],
                'recipient_count' => $resolved['total'],
                'status' => SmsCampaign::STATUS_QUEUED,
                'dispatched_at' => now(),
                'failure_reason' => null,
            ]);

            Audit::log(
                'sms.campaign_queued',
                $campaign,
                $fromScheduled
                    ? "Scheduled SMS campaign {$campaign->name} queued for {$resolved['total']} recipient(s)"
                    : "SMS campaign {$campaign->name} queued from draft for {$resolved['total']} recipient(s)",
                [],
                [
                    'recipients' => $resolved['total'],
                    'audience' => $campaign->audience,
                    'from_scheduled' => $fromScheduled,
                ],
                $school->id,
            );
        });

        SendSmsCampaignJob::dispatch($campaign->id);

        return $campaign->fresh();
    }

    /**
     * Process queued recipient messages through the provider's sendBulk() contract.
     *
     * @return array{total: int, accepted: int, failed: int, pending_configuration: int}
     */
    public function process(int $campaignId): array
    {
        $campaign = SmsCampaign::withoutGlobalScopes()->find($campaignId);
        $empty = ['total' => 0, 'accepted' => 0, 'failed' => 0, 'pending_configuration' => 0];

        if (! $campaign || ! in_array($campaign->status, [SmsCampaign::STATUS_QUEUED, SmsCampaign::STATUS_PROCESSING], true)) {
            return $empty;
        }

        $campaign->update([
            'status' => SmsCampaign::STATUS_PROCESSING,
            'dispatched_at' => $campaign->dispatched_at ?? now(),
        ]);

        $messages = NotificationOutbox::withoutGlobalScopes()
            ->where('school_id', $campaign->school_id)
            ->where('notifiable_type', SmsCampaign::class)
            ->where('notifiable_id', $campaign->id)
            ->where('status', NotificationOutbox::STATUS_QUEUED)
            ->orderBy('id')
            ->get();

        $stats = ['total' => $messages->count(), 'accepted' => 0, 'failed' => 0, 'pending_configuration' => 0];
        $provider = $this->manager->providerFor((int) $campaign->school_id);

        if (! $provider) {
            $reason = $this->manager->unconfiguredReason((int) $campaign->school_id);

            foreach ($messages as $message) {
                $message->update([
                    'status' => NotificationOutbox::STATUS_PENDING_CONFIGURATION,
                    'last_error' => $reason,
                    'provider' => null,
                    'attempts' => $message->attempts + 1,
                ]);

                $this->recordLog($message, 'none', 'pending_configuration', [
                    'error' => $reason,
                ]);

                $stats['pending_configuration']++;
            }
        } else {
            foreach ($messages->chunk(50) as $chunk) {
                $chunk = $chunk->values();

                foreach ($chunk as $message) {
                    $message->update([
                        'status' => NotificationOutbox::STATUS_PROCESSING,
                        'attempts' => $message->attempts + 1,
                    ]);
                }

                $payload = $chunk->map(fn (NotificationOutbox $message) => [
                    'to' => $message->recipient_phone,
                    'message' => $message->body,
                ])->all();

                $results = $provider->sendBulk($payload);

                foreach ($chunk as $index => $message) {
                    $result = $results[$index] ?? new SmsResult(
                        'failed',
                        error: 'No response was returned by the SMS gateway for this recipient.',
                    );

                    $recorded = $this->recordResult($message, $provider->name(), $result);

                    if ($recorded === 'accepted') {
                        $stats['accepted']++;
                    } elseif ($recorded === 'pending_configuration') {
                        $stats['pending_configuration']++;
                    } else {
                        $stats['failed']++;
                    }
                }
            }
        }

        $failed = $stats['accepted'] <= 0;
        $failureReason = null;

        if ($failed) {
            $failureReason = ($stats['total'] > 0 && $stats['pending_configuration'] === $stats['total'])
                ? 'No SMS gateway is configured; all recipient messages remain pending configuration.'
                : 'No recipient message was accepted by the SMS gateway.';
        }

        $campaign->update([
            'status' => $failed
                ? SmsCampaign::STATUS_FAILED
                : SmsCampaign::STATUS_DISPATCHED,
            'failure_reason' => $failureReason,
        ]);

        Audit::log(
            'sms.campaign_dispatched',
            $campaign,
            "SMS campaign {$campaign->name} processed: {$stats['accepted']} accepted, {$stats['failed']} failed, {$stats['pending_configuration']} pending configuration",
            [],
            $stats,
            (int) $campaign->school_id,
        );

        return $stats;
    }

    public function markFailed(int $campaignId, string $error): void
    {
        $campaign = SmsCampaign::withoutGlobalScopes()->find($campaignId);

        if (! $campaign || ! in_array($campaign->status, [
            SmsCampaign::STATUS_QUEUED,
            SmsCampaign::STATUS_PROCESSING,
            SmsCampaign::STATUS_SCHEDULED,
        ], true)) {
            return;
        }

        DB::transaction(function () use ($campaign, $error) {
            NotificationOutbox::withoutGlobalScopes()
                ->where('school_id', $campaign->school_id)
                ->where('notifiable_type', SmsCampaign::class)
                ->where('notifiable_id', $campaign->id)
                ->whereIn('status', [NotificationOutbox::STATUS_QUEUED, NotificationOutbox::STATUS_PROCESSING])
                ->update([
                    'status' => NotificationOutbox::STATUS_FAILED,
                    'last_error' => $error,
                ]);

            $campaign->update([
                'status' => SmsCampaign::STATUS_FAILED,
                'failure_reason' => $error,
            ]);

            Audit::log(
                'sms.campaign_failed',
                $campaign,
                "SMS campaign {$campaign->name} failed: {$error}",
                [],
                ['error' => $error],
                (int) $campaign->school_id,
            );
        });
    }

    /**
     * @param  array<int, array{name: string, phone: string, type: string, context: string, id: int|null}>  $recipients
     */
    protected function queueRecipients(SmsCampaign $campaign, array $recipients): int
    {
        $queued = 0;

        foreach ($recipients as $recipient) {
            $key = preg_replace('/[^0-9+]/', '', $recipient['phone']) ?: $recipient['phone'];
            $idempotencyKey = 'campaign:'.$campaign->id.':'.sha1((string) $key);

            $outbox = NotificationOutbox::withoutGlobalScopes()->firstOrCreate(
                ['idempotency_key' => $idempotencyKey],
                [
                    'school_id' => $campaign->school_id,
                    'event_type' => 'sms.campaign',
                    'channel' => 'sms',
                    'recipient_name' => $recipient['name'],
                    'recipient_phone' => $recipient['phone'],
                    'body' => $campaign->body,
                    'notifiable_type' => SmsCampaign::class,
                    'notifiable_id' => $campaign->id,
                    'status' => NotificationOutbox::STATUS_QUEUED,
                    'attempts' => 0,
                    'max_attempts' => 1,
                    'payload' => [
                        'campaign_id' => $campaign->id,
                        'campaign_name' => $campaign->name,
                        'recipient_type' => $recipient['type'],
                        'context' => $recipient['context'],
                    ],
                    'available_at' => now(),
                ],
            );

            if ($outbox->wasRecentlyCreated) {
                $queued++;
            }
        }

        return $queued;
    }

    protected function recordResult(NotificationOutbox $message, string $providerName, SmsResult $result): string
    {
        $accepted = in_array($result->status, ['accepted', 'sandbox_accepted'], true);
        $status = match ($result->status) {
            'sandbox_accepted' => NotificationOutbox::STATUS_SANDBOX_ACCEPTED,
            'accepted' => NotificationOutbox::STATUS_ACCEPTED,
            'pending_configuration' => NotificationOutbox::STATUS_PENDING_CONFIGURATION,
            default => NotificationOutbox::STATUS_FAILED,
        };

        $message->update([
            'status' => $status,
            'provider' => $providerName,
            'provider_message_id' => $result->providerMessageId,
            'submitted_at' => $accepted ? now() : null,
            'last_error' => $accepted ? null : ($result->error ?? 'The SMS gateway rejected the message.'),
        ]);

        $this->recordLog($message, $providerName, $result->status, [
            'http_status' => $result->httpStatus,
            'request_payload' => ['to' => $message->recipient_phone, 'message' => $message->body],
            'response_body' => $result->responseBody,
            'error' => $result->error,
        ]);

        if ($accepted) {
            return 'accepted';
        }

        return $result->status === 'pending_configuration' ? 'pending_configuration' : 'failed';
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function recordLog(NotificationOutbox $message, string $providerName, string $status, array $extra = []): void
    {
        SmsLog::query()->create(array_merge([
            'notification_outbox_id' => $message->id,
            'school_id' => $message->school_id,
            'provider' => $providerName,
            'direction' => 'outbound',
            'phone' => $message->recipient_phone,
            'body' => $message->body,
            'status' => $status,
        ], $extra));
    }
}
