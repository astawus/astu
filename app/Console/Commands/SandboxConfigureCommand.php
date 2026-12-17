<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\InteractsWithSandbox;
use App\Models\Integration;
use App\Models\School;
use App\Services\Payments\PaymentManager;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SandboxConfigureCommand extends Command
{
    use InteractsWithSandbox;

    protected $signature = 'sandbox:configure
        {--school= : School ID or code (required when more than one school exists)}
        {--type=both : Integration type to configure: sms, payment or both}
        {--payment-provider=telebirr : Payment provider slug to configure in sandbox mode}
        {--force : Rotate the webhook secret and reset an existing integration to sandbox mode}';

    protected $description = 'Configure local SMS/payment sandbox integrations with generated webhook secrets (no real gateway is contacted)';

    public function handle(): int
    {
        $type = (string) $this->option('type');
        $paymentProvider = (string) $this->option('payment-provider');

        if (! in_array($type, ['sms', 'payment', 'both'], true)) {
            $this->error('The --type option must be sms, payment or both.');

            return self::FAILURE;
        }

        if (! in_array($paymentProvider, PaymentManager::ONLINE_PROVIDERS, true)) {
            $this->error('The --payment-provider option must be one of: '.implode(', ', PaymentManager::ONLINE_PROVIDERS).'.');

            return self::FAILURE;
        }

        /** @var School|null $school */
        $school = $this->resolveSchoolOption();

        if (! $school) {
            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        $lines = [];

        if (in_array($type, ['sms', 'both'], true)) {
            $existing = Integration::query()
                ->where('school_id', $school->id)
                ->where('type', 'sms')
                ->where('provider', 'generic_http')
                ->first();

            if ($existing && $existing->is_enabled && $existing->mode === 'live' && ! $force) {
                $this->error('An enabled live generic_http SMS integration exists. Refusing to switch it to sandbox without --force.');

                return self::FAILURE;
            }

            $config = $existing?->config ?? [];
            $secret = $force || empty($config['webhook_secret']) ? Str::random(48) : (string) $config['webhook_secret'];
            $config['webhook_secret'] = $secret;
            $config['sender_id'] = $config['sender_id'] ?? 'IEMS-SANDBOX';

            Integration::query()->updateOrCreate(
                ['school_id' => $school->id, 'type' => 'sms', 'provider' => 'generic_http'],
                ['is_enabled' => true, 'mode' => 'sandbox', 'config' => $config],
            );

            $lines[] = ['SMS sandbox', 'generic_http', $secret, url('/sms/callback/sandbox:generic_http')];
        }

        if (in_array($type, ['payment', 'both'], true)) {
            $existing = Integration::query()
                ->where('school_id', $school->id)
                ->where('type', 'payment')
                ->where('provider', $paymentProvider)
                ->first();

            if ($existing && $existing->is_enabled && $existing->mode === 'live' && ! $force) {
                $this->error("An enabled live {$paymentProvider} integration exists. Refusing to switch it to sandbox without --force.");

                return self::FAILURE;
            }

            $config = $existing?->config ?? [];
            $secret = $force || empty($config['webhook_secret']) ? Str::random(48) : (string) $config['webhook_secret'];
            $config['webhook_secret'] = $secret;
            $config['merchant_id'] = $config['merchant_id'] ?? 'SBX-MERCHANT';
            $config['short_code'] = $config['short_code'] ?? 'SBX';

            Integration::query()->updateOrCreate(
                ['school_id' => $school->id, 'type' => 'payment', 'provider' => $paymentProvider],
                ['is_enabled' => true, 'mode' => 'sandbox', 'config' => $config],
            );

            $lines[] = ['Payment sandbox', $paymentProvider, $secret, url('/payments/callback/sandbox:'.$paymentProvider)];
        }

        $this->info("Sandbox integrations configured for {$school->name} (school #{$school->id}).");
        $this->table(['Integration', 'Provider', 'Webhook secret (local only)', 'Callback URL'], $lines);
        $this->line('Sandbox mode never contacts a real gateway or moves money. Use the simulate commands to exercise signed callbacks locally.');

        Audit::log(
            'sandbox.configured',
            $school,
            "Sandbox integrations configured ({$type})",
            [],
            ['type' => $type, 'payment_provider' => $paymentProvider],
            $school->id,
        );

        return self::SUCCESS;
    }
}
