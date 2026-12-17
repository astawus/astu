<?php

namespace App\Services\Payments;

use App\Models\Integration;
use App\Services\Payments\Adapters\HttpPaymentGateway;
use App\Services\Payments\Adapters\SandboxPaymentGateway;

class PaymentManager
{
    /**
     * Providers with an online adapter contract. Bank transfer and cash stay manual.
     *
     * @var array<int, string>
     */
    public const ONLINE_PROVIDERS = ['telebirr', 'cbe_birr', 'ebirr_kafi', 'ebirr_coopay'];

    /**
     * Resolve the usable online gateway for a school. Live gateways take precedence
     * over sandbox gateways; test mode is never treated as live or sandbox.
     */
    public function gatewayFor(?int $schoolId): ?PaymentGateway
    {
        if (! $schoolId) {
            return null;
        }

        $integrations = Integration::query()
            ->where('school_id', $schoolId)
            ->where('type', 'payment')
            ->where('is_enabled', true)
            ->orderBy('id')
            ->get();

        $fallback = null;

        foreach ($integrations as $integration) {
            $gateway = $this->gatewayForIntegration($integration);

            if (! $gateway) {
                continue;
            }

            if ($gateway->mode() === 'live') {
                return $gateway;
            }

            $fallback ??= $gateway;
        }

        return $fallback;
    }

    /**
     * Build a usable gateway for an enabled integration, requiring complete credentials.
     */
    public function gatewayForIntegration(Integration $integration): ?PaymentGateway
    {
        if ($integration->type !== 'payment' || ! $integration->is_enabled) {
            return null;
        }

        if (! in_array($integration->provider, self::ONLINE_PROVIDERS, true)) {
            return null;
        }

        $mode = $integration->mode ?: 'test';
        $config = $integration->config ?? [];

        if ($mode === 'sandbox') {
            if (empty($config['webhook_secret'])) {
                return null;
            }

            return new SandboxPaymentGateway($integration->provider, $config);
        }

        if ($mode === 'live') {
            if (empty($config['base_url']) || empty($config['api_key']) || empty($config['merchant_id']) || empty($config['webhook_secret'])) {
                return null;
            }

            return new HttpPaymentGateway($integration->provider, $config);
        }

        return null;
    }

    /**
     * Build the callback/reconciliation adapter for an integration, even if the
     * initiation credentials are incomplete. It is not used for initiation until
     * gatewayForIntegration() accepts the configuration.
     */
    public function adapterForIntegration(Integration $integration): ?PaymentGateway
    {
        if ($integration->type !== 'payment') {
            return null;
        }

        if (! in_array($integration->provider, self::ONLINE_PROVIDERS, true)) {
            return null;
        }

        $mode = $integration->mode ?: 'test';
        $config = $integration->config ?? [];

        return match ($mode) {
            'sandbox' => new SandboxPaymentGateway($integration->provider, $config),
            'live' => new HttpPaymentGateway($integration->provider, $config),
            default => null,
        };
    }

    public function unconfiguredReason(?int $schoolId): string
    {
        if (! $schoolId) {
            return 'No school context is available for online payments.';
        }

        $integrations = Integration::query()
            ->where('school_id', $schoolId)
            ->where('type', 'payment')
            ->orderBy('id')
            ->get();

        if ($integrations->isEmpty()) {
            return 'No payment integration is configured for this school. Manual payment recording remains available.';
        }

        $enabled = $integrations->where('is_enabled', true);

        if ($enabled->isEmpty()) {
            return 'Payment integrations exist but are disabled. Enable a live or sandbox integration in Settings.';
        }

        $online = $enabled->whereIn('provider', self::ONLINE_PROVIDERS);

        if ($online->isEmpty()) {
            return 'Only manual payment methods are configured; online payment initiation is not available.';
        }

        foreach ($online as $integration) {
            if (($integration->mode ?: 'test') === 'live') {
                return 'The '.$integration->provider.' integration is in live mode but its credentials are incomplete (base URL, API key, merchant ID and webhook secret are required).';
            }
        }

        foreach ($online as $integration) {
            if ($integration->mode === 'sandbox') {
                return 'The '.$integration->provider.' sandbox integration is missing a webhook secret.';
            }
        }

        return 'The payment integration is in test mode. Online payment initiation requires live credentials or an explicitly enabled sandbox integration.';
    }
}
