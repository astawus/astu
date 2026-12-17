<?php

namespace App\Services\Sms\Providers;

use App\Services\Sms\Concerns\HandlesSmsCallbacks;
use App\Services\Sms\SmsProvider;
use App\Services\Sms\SmsResult;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Configurable HTTP adapter for any REST SMS gateway.
 *
 * Config keys:
 *  - endpoint (required)
 *  - method: POST|GET
 *  - auth_header: e.g. "Authorization"
 *  - auth_scheme: e.g. "Bearer" (prefix), optional
 *  - api_key: optional credential
 *  - to_field, message_field, sender_field, sender_id
 *  - extra: array merged into the payload
 *  - message_id_path: dot path in the JSON response holding the provider message id
 */
class GenericHttpProvider implements SmsProvider
{
    use HandlesSmsCallbacks;

    public function __construct(protected array $config) {}

    public function name(): string
    {
        return 'generic_http';
    }

    /**
     * @param  array<int, array{to: string, message: string}>  $messages
     * @return array<int, SmsResult>
     */
    public function sendBulk(array $messages): array
    {
        return array_map(fn (array $message) => $this->send($message['to'], $message['message']), $messages);
    }

    public function send(string $to, string $message): SmsResult
    {
        $payload = array_filter([
            $this->config['to_field'] ?? 'to' => $to,
            $this->config['message_field'] ?? 'message' => $message,
            $this->config['sender_field'] ?? 'sender' => $this->config['sender_id'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $payload = array_merge($payload, $this->config['extra'] ?? []);

        $request = Http::acceptJson()->timeout(20);

        if (! empty($this->config['auth_header']) && ! empty($this->config['api_key'])) {
            $scheme = trim((string) ($this->config['auth_scheme'] ?? ''));
            $request = $request->withHeaders([
                $this->config['auth_header'] => trim($scheme.' '.$this->config['api_key']),
            ]);
        }

        try {
            $response = strtoupper((string) ($this->config['method'] ?? 'POST')) === 'GET'
                ? $request->get($this->config['endpoint'], $payload)
                : $request->post($this->config['endpoint'], $payload);
        } catch (Throwable $e) {
            return new SmsResult('failed', error: $e->getMessage(), requestPayload: $payload);
        }

        $body = $response->body();

        if ($response->successful()) {
            $path = $this->config['message_id_path'] ?? null;
            $messageId = $path ? data_get($response->json() ?: [], $path) : null;

            return SmsResult::accepted(
                $messageId ? (string) $messageId : null,
                $response->status(),
                $body,
            );
        }

        return SmsResult::failed(
            'The SMS gateway returned HTTP '.$response->status().'.',
            $response->status(),
            $body,
        );
    }
}
