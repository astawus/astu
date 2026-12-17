<?php

namespace App\Services\Sms\Providers;

use App\Services\Sms\Concerns\HandlesSmsCallbacks;
use App\Services\Sms\SmsProvider;
use App\Services\Sms\SmsResult;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Afromessage (https://afromessage.com) SMS gateway adapter.
 *
 * Requires a live API key and sender identifier. When the request fails the
 * failure is reported honestly; nothing is marked as delivered.
 */
class AfromessageProvider implements SmsProvider
{
    use HandlesSmsCallbacks;

    public function __construct(protected array $config) {}

    public function name(): string
    {
        return 'afromessage';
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
        $payload = [
            'to' => $this->normalise($to),
            'message' => $message,
        ];

        if (! empty($this->config['sender_id'])) {
            $payload['from'] = $this->config['sender_id'];
        }

        try {
            $response = Http::withToken((string) $this->config['api_key'])
                ->acceptJson()
                ->timeout(20)
                ->post($this->config['endpoint'] ?? 'https://api.afromessage.com/api/send', $payload);
        } catch (Throwable $e) {
            return new SmsResult('failed', error: $e->getMessage(), requestPayload: $payload);
        }

        $body = $response->body();
        $data = $response->json() ?: [];

        $messageId = data_get($data, 'response.message_id') ?? data_get($data, 'message_id');

        if ($response->successful() && (data_get($data, 'acknowledge') === 'success' || $messageId)) {
            return SmsResult::accepted(
                $messageId ? (string) $messageId : null,
                $response->status(),
                $body,
            );
        }

        return SmsResult::failed(
            data_get($data, 'response.errors.0') ?? data_get($data, 'message') ?? 'The SMS gateway rejected the message.',
            $response->status(),
            $body,
        );
    }

    protected function normalise(string $phone): string
    {
        $digits = preg_replace('/[^\d+]/', '', $phone);

        if (str_starts_with($digits, '+251')) {
            return $digits;
        }

        if (str_starts_with($digits, '251')) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '0')) {
            return '+251'.substr($digits, 1);
        }

        return $digits;
    }
}
