<?php

namespace App\Services\Payments\Adapters;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\Concerns\HandlesPaymentCallbacks;
use App\Services\Payments\PaymentGateway;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Configurable live HTTP adapter for Ethiopian payment providers.
 *
 * Endpoints belong in the integration config (base_url + optional initiate_path /
 * verify_path) so schools can use their own merchant environments. The final request
 * mapping must be aligned with each provider's official specification once credentials
 * and documentation are supplied; nothing here marks a payment verified.
 */
class HttpPaymentGateway implements PaymentGateway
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
        return 'live';
    }

    public function initiate(Invoice $invoice, array $intent): array
    {
        $url = $this->endpointUrl($this->config['initiate_path'] ?? 'payments/initiate');

        if ($url === null) {
            return ['status' => 'failed', 'error' => 'The payment provider base URL is not configured.'];
        }

        $payload = array_filter([
            'merchant_id' => $this->config['merchant_id'] ?? null,
            'short_code' => $this->config['short_code'] ?? null,
            'amount' => round((float) $intent['amount'], 2),
            'currency' => $intent['currency'] ?? ($invoice->currency ?: 'ETB'),
            'reference' => $intent['reference'] ?? $invoice->invoice_number,
            'invoice_number' => $invoice->invoice_number,
            'phone' => $intent['phone'] ?? null,
            'channel' => $intent['channel'] ?? null,
            'callback_url' => url('/payments/callback/'.$this->provider),
        ], fn ($value) => $value !== null && $value !== '');

        $request = Http::acceptJson()->timeout(20);

        if (! empty($this->config['api_key'])) {
            $request = $request->withToken((string) $this->config['api_key']);
        }

        try {
            $response = $request->post($url, $payload);
        } catch (Throwable $e) {
            return ['status' => 'failed', 'error' => $e->getMessage()];
        }

        $body = $response->json();
        $data = is_array($body) ? $body : [];

        if (! $response->successful()) {
            return [
                'status' => 'failed',
                'error' => (string) (data_get($data, 'message') ?? data_get($data, 'error') ?? 'The payment provider returned HTTP '.$response->status().'.'),
            ];
        }

        $redirect = data_get($data, 'redirect_url')
            ?? data_get($data, 'checkout_url')
            ?? data_get($data, 'payment_url')
            ?? data_get($data, 'data.redirect_url');

        $reference = data_get($data, 'provider_transaction_id')
            ?? data_get($data, 'transaction_id')
            ?? data_get($data, 'tx_ref')
            ?? data_get($data, 'reference')
            ?? data_get($data, 'data.id')
            ?? data_get($data, 'id');

        if (! $redirect && ! $reference) {
            return [
                'status' => 'failed',
                'error' => 'The payment provider returned an unexpected response without a redirect URL or transaction reference.',
            ];
        }

        return [
            'status' => 'initiated',
            'redirect_url' => $redirect ? (string) $redirect : null,
            'provider_reference' => $reference ? (string) $reference : null,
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
        if (empty($this->config['verify_path'])) {
            return [
                'status' => 'unknown',
                'evidence' => ['reason' => 'Reconciliation endpoint path (verify_path) is not configured in the integration.'],
            ];
        }

        $url = $this->endpointUrl((string) $this->config['verify_path']);

        if ($url === null) {
            return [
                'status' => 'unknown',
                'evidence' => ['reason' => 'The payment provider base URL is not configured.'],
            ];
        }

        $request = Http::acceptJson()->timeout(20);

        if (! empty($this->config['api_key'])) {
            $request = $request->withToken((string) $this->config['api_key']);
        }

        try {
            $response = $request->get($url, array_filter([
                'merchant_id' => $this->config['merchant_id'] ?? null,
                'transaction_id' => $payment->provider_transaction_id,
                'reference' => $payment->reference,
            ], fn ($value) => $value !== null && $value !== ''));
        } catch (Throwable $e) {
            return [
                'status' => 'unknown',
                'evidence' => ['error' => $e->getMessage()],
            ];
        }

        $data = $response->json();
        $parsed = $this->parseGenericCallback(json_encode(is_array($data) ? $data : []) ?: '{}');

        if (! $response->successful()) {
            return [
                'status' => 'unknown',
                'evidence' => ['http_status' => $response->status(), 'body' => $response->body()],
            ];
        }

        $status = match ($parsed['status'] ?? 'unknown') {
            'confirmed' => 'confirmed',
            'failed' => 'failed',
            default => 'unknown',
        };

        return [
            'status' => $status,
            'evidence' => [
                'http_status' => $response->status(),
                'provider_status' => $parsed['provider_status'] ?? null,
                'provider_transaction_id' => $parsed['provider_transaction_id'] ?? null,
                'amount' => $parsed['amount'] ?? null,
            ],
        ];
    }

    protected function endpointUrl(string $path): ?string
    {
        $baseUrl = trim((string) ($this->config['base_url'] ?? ''));

        if ($baseUrl === '') {
            return null;
        }

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }
}
