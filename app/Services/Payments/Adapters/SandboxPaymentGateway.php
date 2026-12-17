<?php

namespace App\Services\Payments\Adapters;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\Concerns\HandlesPaymentCallbacks;
use App\Services\Payments\PaymentGateway;
use Illuminate\Support\Str;

/**
 * Local sandbox payment driver. It never contacts a provider and never moves money.
 * Initiations are recorded as pending payments only and callbacks must still carry a
 * valid signature; a finance officer always verifies manually.
 */
class SandboxPaymentGateway implements PaymentGateway
{
    use HandlesPaymentCallbacks;

    public function __construct(
        protected string $provider,
        protected array $config,
    ) {}

    public function name(): string
    {
        return $this->provider;
    }

    public function mode(): string
    {
        return 'sandbox';
    }

    public function initiate(Invoice $invoice, array $intent): array
    {
        return [
            'status' => 'sandbox_initiated',
            'redirect_url' => null,
            'provider_reference' => 'SBX-'.strtoupper(Str::random(12)),
        ];
    }

    public function verifySignature(array $headers, string $rawBody, array $config): bool
    {
        return $this->verifyHmacSignature($headers, $rawBody, $config);
    }

    public function parseCallback(array $headers, string $rawBody, array $config): array
    {
        return $this->parseGenericCallback($rawBody);
    }

    public function reconcile(Payment $payment): array
    {
        return [
            'status' => 'sandbox_no_ledger',
            'evidence' => [
                'reason' => 'Sandbox gateway has no external ledger. Use the callback simulation command to test notifications.',
            ],
        ];
    }
}
