<?php

namespace App\Services\Sms;

use App\Models\Integration;

class SmsManager
{
    /**
     * Provider slugs supported by the SMS adapter contract.
     *
     * @var array<int, string>
     */
    public const PROVIDERS = ['afromessage', 'generic_http'];

    /**
     * Resolve the usable SMS provider for a school. A live integration takes
     * precedence over a sandbox integration; test/log mode never yields a provider.
     */
    public function providerFor(?int $schoolId): ?SmsProvider
    {
        if (! $schoolId) {
            return null;
        }

        $integrations = Integration::query()
            ->where('school_id', $schoolId)
            ->where('type', 'sms')
            ->where('is_enabled', true)
            ->orderBy('id')
            ->get();

        $fallback = null;

        foreach ($integrations as $integration) {
            $provider = $this->providerForIntegration($integration);

            if (! $provider) {
                continue;
            }

            if (! $provider instanceof Providers\SandboxSmsProvider) {
                return $provider;
            }

            $fallback ??= $provider;
        }

        return $fallback;
    }

    /**
     * Build a usable provider for an enabled SMS integration.
     */
    public function providerForIntegration(Integration $integration): ?SmsProvider
    {
        if ($integration->type !== 'sms' || ! $integration->is_enabled) {
            return null;
        }

        if (! in_array($integration->provider, self::PROVIDERS, true)) {
            return null;
        }

        $mode = $integration->mode ?: 'log';
        $config = $integration->config ?? [];

        if ($mode === 'sandbox') {
            if (empty($config['webhook_secret'])) {
                return null;
            }

            return new Providers\SandboxSmsProvider($integration->provider, $config);
        }

        if ($mode !== 'live') {
            return null;
        }

        return match ($integration->provider) {
            'afromessage' => ! empty($config['api_key'])
                ? new Providers\AfromessageProvider($config)
                : null,
            'generic_http' => ! empty($config['endpoint'])
                ? new Providers\GenericHttpProvider($config)
                : null,
            default => null,
        };
    }

    /**
     * Build the adapter used only for inbound delivery-receipt callbacks.
     */
    public function callbackAdapterForIntegration(Integration $integration): ?SmsProvider
    {
        if ($integration->type !== 'sms' || ! in_array($integration->provider, self::PROVIDERS, true)) {
            return null;
        }

        $mode = $integration->mode ?: 'log';
        $config = $integration->config ?? [];

        if (empty($config['webhook_secret'])) {
            return null;
        }

        return match ($mode) {
            'sandbox' => new Providers\SandboxSmsProvider($integration->provider, $config),
            'live' => $integration->provider === 'afromessage'
                ? new Providers\AfromessageProvider($config)
                : new Providers\GenericHttpProvider($config),
            default => null,
        };
    }

    /**
     * Find the enabled integration addressed by a callback URL segment.
     *
     * The provider segment is the provider slug ("generic_http") for live
     * integration callbacks or "sandbox:generic_http" for sandbox callbacks.
     */
    public function callbackIntegrationFor(string $providerSegment, ?int $schoolId = null, ?string $schoolCode = null): ?Integration
    {
        $mode = 'live';

        if (str_starts_with($providerSegment, 'sandbox:')) {
            $mode = 'sandbox';
            $providerSegment = substr($providerSegment, strlen('sandbox:'));
        }

        if (! in_array($providerSegment, self::PROVIDERS, true)) {
            return null;
        }

        $query = Integration::query()
            ->where('type', 'sms')
            ->where('provider', $providerSegment)
            ->where('mode', $mode)
            ->where('is_enabled', true);

        if ($schoolId) {
            $query->where('school_id', $schoolId);
        } elseif ($schoolCode) {
            $query->whereHas('school', fn ($school) => $school->where('code', $schoolCode));
        }

        $matches = $query->get();

        if ($matches->count() === 1) {
            return $matches->first();
        }

        if ($matches->isEmpty() && ($schoolId || $schoolCode)) {
            return null;
        }

        // Without a school hint in the URL, try the callback payload hint next.
        return null;
    }

    /**
     * Describe why no provider is available, for honest status messages.
     */
    public function unconfiguredReason(?int $schoolId): string
    {
        if (! $schoolId) {
            return 'No school context is available for SMS delivery.';
        }

        $integrations = Integration::query()
            ->where('school_id', $schoolId)
            ->where('type', 'sms')
            ->orderBy('id')
            ->get();

        if ($integrations->isEmpty()) {
            return 'No SMS gateway is configured for this school. Configure one under Settings - Integrations.';
        }

        $enabled = $integrations->where('is_enabled', true);

        if ($enabled->isEmpty()) {
            return 'The SMS integration for this school is disabled.';
        }

        foreach ($enabled as $integration) {
            $mode = $integration->mode ?: 'log';

            if (! in_array($integration->provider, self::PROVIDERS, true)) {
                continue;
            }

            if ($mode === 'sandbox') {
                if (empty(($integration->config ?? [])['webhook_secret'])) {
                    return 'The SMS sandbox integration is missing a webhook secret. Run php artisan sandbox:configure or set one in Settings.';
                }

                continue;
            }

            if ($mode === 'test') {
                return 'The SMS integration is in test mode. Messages are not sent until live credentials or sandbox mode are configured.';
            }

            if ($mode !== 'live') {
                return 'The SMS integration is not in live or sandbox mode. Messages are not sent.';
            }

            $config = $integration->config ?? [];

            if ($integration->provider === 'afromessage' && ! empty($config['api_key'])) {
                continue;
            }

            if ($integration->provider === 'generic_http' && ! empty($config['endpoint'])) {
                continue;
            }

            return 'The SMS integration is enabled in live mode but its credentials are incomplete.';
        }

        return 'The SMS integration is enabled but its credentials are incomplete.';
    }
}
