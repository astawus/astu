<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\InteractsWithSandbox;
use App\Models\Integration;
use App\Models\NotificationOutbox;
use App\Models\School;
use App\Services\Sms\SmsWebhookService;
use Illuminate\Console\Command;

class SmsSimulateDeliveryCommand extends Command
{
    use InteractsWithSandbox;

    protected $signature = 'sms:simulate-delivery
        {--school= : School ID or code}
        {--outbox= : Outbox message ID (defaults to the latest sandbox_accepted message)}
        {--message-id= : Provider message id (defaults to the outbox provider message id)}
        {--status=delivered : Receipt status: delivered, failed or accepted}
        {--bad-signature : Send a deliberately invalid signature}
        {--fixture= : JSON fixture file supporting message_id, status, school_id, school_code, phone and outbox_id tokens}';

    protected $description = 'Simulate a signed SMS delivery-receipt callback through the real webhook service using a sandbox integration';

    public function handle(SmsWebhookService $service): int
    {
        /** @var School|null $school */
        $school = $this->resolveSchoolOption();

        if (! $school) {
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

        $secret = (string) (($integration->config ?? [])['webhook_secret'] ?? '');

        if ($secret === '') {
            $this->error('The SMS sandbox integration has no webhook secret. Run php artisan sandbox:configure --force.');

            return self::FAILURE;
        }

        $outboxId = $this->option('outbox');
        $outboxQuery = NotificationOutbox::withoutGlobalScopes()->where('school_id', $school->id);

        if ($outboxId !== null && $outboxId !== '') {
            $outbox = (clone $outboxQuery)->find((int) $outboxId);

            if (! $outbox) {
                $this->error("Outbox message not found in this school: {$outboxId}");

                return self::FAILURE;
            }
        } else {
            $outbox = (clone $outboxQuery)
                ->where('status', NotificationOutbox::STATUS_SANDBOX_ACCEPTED)
                ->whereNotNull('provider_message_id')
                ->orderByDesc('id')
                ->first();

            if (! $outbox) {
                $this->error('No sandbox_accepted outbox message with a provider message id was found. Send a test SMS first.');

                return self::FAILURE;
            }
        }

        $messageId = (string) ($this->option('message-id') ?: $outbox->provider_message_id);
        $status = (string) $this->option('status');

        if (! in_array($status, ['delivered', 'failed', 'accepted'], true)) {
            $this->error('The --status option must be delivered, failed or accepted.');

            return self::FAILURE;
        }

        $fixture = $this->option('fixture');

        if ($fixture) {
            $loaded = $this->loadFixtureJson((string) $fixture, [
                'message_id' => $messageId,
                'status' => $status,
                'school_id' => $school->id,
                'school_code' => $school->code,
                'phone' => $outbox->recipient_phone,
                'outbox_id' => $outbox->id,
            ]);

            if (! $loaded) {
                return self::FAILURE;
            }

            $raw = $loaded['raw'];
        } else {
            $raw = json_encode([
                'message_id' => $messageId,
                'status' => $status,
                'phone' => $outbox->recipient_phone,
                'school_id' => $school->id,
                'school_code' => $school->code,
            ], JSON_UNESCAPED_SLASHES) ?: '{}';
        }

        $headers = $this->callbackHeaders($raw, $secret, (bool) $this->option('bad-signature'));
        $result = $service->handle('sandbox:'.$integration->provider, $headers, $raw);

        $this->line("HTTP {$result['http_status']}");
        $this->line(json_encode($result['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');

        return $result['http_status'] >= 400 ? self::FAILURE : self::SUCCESS;
    }
}
