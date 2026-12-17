<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\InteractsWithSandbox;
use App\Models\Integration;
use App\Models\NotificationOutbox;
use App\Models\School;
use App\Models\SmsLog;
use App\Services\Sms\Providers\SandboxSmsProvider;
use App\Services\Sms\SmsManager;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SmsSimulateBulkCommand extends Command
{
    use InteractsWithSandbox;

    protected $signature = 'sms:simulate-bulk
        {--school= : School ID or code}
        {--count=3 : Number of simulated messages (1-50)}
        {--to= : Optional recipient phone to repeat for every message}
        {--message= : Optional message body}';

    protected $description = 'Simulate a bulk SMS batch through the sandbox sendBulk contract (refused when a live SMS integration is enabled)';

    public function handle(SmsManager $manager): int
    {
        /** @var School|null $school */
        $school = $this->resolveSchoolOption();

        if (! $school) {
            return self::FAILURE;
        }

        $count = (int) $this->option('count');

        if ($count < 1 || $count > 50) {
            $this->error('The --count option must be between 1 and 50.');

            return self::FAILURE;
        }

        $hasLive = Integration::query()
            ->where('school_id', $school->id)
            ->where('type', 'sms')
            ->where('is_enabled', true)
            ->where('mode', 'live')
            ->exists();

        if ($hasLive) {
            $this->error('Refusing sandbox bulk simulation: an enabled live SMS integration exists for this school.');

            return self::FAILURE;
        }

        $integration = Integration::query()
            ->where('school_id', $school->id)
            ->where('type', 'sms')
            ->where('mode', 'sandbox')
            ->where('is_enabled', true)
            ->orderBy('id')
            ->first();

        if (! $integration) {
            $this->error('No enabled SMS sandbox integration found. Run php artisan sandbox:configure first.');

            return self::FAILURE;
        }

        $provider = $manager->providerForIntegration($integration);

        if (! $provider instanceof SandboxSmsProvider) {
            $this->error('The SMS sandbox integration is not usable (check its webhook secret and provider).');

            return self::FAILURE;
        }

        $messages = [];

        for ($index = 1; $index <= $count; $index++) {
            $phone = $this->option('to');
            $phone = $phone !== null && $phone !== '' ? (string) $phone : sprintf('+2519110%05d', $index);
            $body = $this->option('message');
            $body = $body !== null && $body !== '' ? (string) $body : "IEMS sandbox bulk message #{$index} for {$school->name}. No real SMS was sent.";

            $messages[] = ['to' => $phone, 'message' => $body];
        }

        $results = $provider->sendBulk($messages);
        $rows = [];

        foreach ($messages as $index => $message) {
            $result = $results[$index] ?? null;

            if (! $result) {
                continue;
            }

            $status = $result->status === 'sandbox_accepted'
                ? NotificationOutbox::STATUS_SANDBOX_ACCEPTED
                : NotificationOutbox::STATUS_FAILED;

            $outbox = NotificationOutbox::withoutGlobalScopes()->create([
                'school_id' => $school->id,
                'event_type' => 'sms.sandbox_bulk',
                'idempotency_key' => 'sandbox-bulk:'.$school->id.':'.Str::uuid(),
                'channel' => 'sms',
                'recipient_name' => 'Sandbox bulk recipient',
                'recipient_phone' => $message['to'],
                'body' => $message['message'],
                'status' => $status,
                'provider' => $provider->name(),
                'provider_message_id' => $result->providerMessageId,
                'attempts' => 1,
                'max_attempts' => 1,
                'last_error' => $result->error,
                'payload' => ['simulated_bulk' => true],
                'available_at' => now(),
                'submitted_at' => now(),
            ]);

            SmsLog::query()->create([
                'notification_outbox_id' => $outbox->id,
                'school_id' => $school->id,
                'provider' => $provider->name(),
                'direction' => 'outbound',
                'phone' => $message['to'],
                'body' => $message['message'],
                'status' => $result->status,
                'http_status' => $result->httpStatus,
                'request_payload' => ['to' => $message['to'], 'message' => $message['message']],
                'response_body' => $result->responseBody,
                'error' => $result->error,
            ]);

            $rows[] = [$outbox->id, $message['to'], $status, $outbox->provider_message_id];
        }

        $this->info("Simulated a sandbox bulk batch of {$count} message(s) for {$school->name}. No real SMS was sent.");
        $this->table(['Outbox ID', 'Phone', 'Status', 'Sandbox message id'], $rows);

        Audit::log(
            'sms.sandbox_bulk_simulated',
            $school,
            "Simulated sandbox bulk SMS batch of {$count} message(s)",
            [],
            ['count' => $count, 'provider' => $provider->name()],
            $school->id,
        );

        return self::SUCCESS;
    }
}
