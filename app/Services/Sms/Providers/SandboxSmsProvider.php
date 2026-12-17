<?php

namespace App\Services\Sms\Providers;

use App\Services\Sms\Concerns\HandlesSmsCallbacks;
use App\Services\Sms\SmsProvider;
use App\Services\Sms\SmsResult;
use Illuminate\Support\Str;

/**
 * Local sandbox SMS driver. It never contacts a provider and never sends a real message.
 * Messages are stored as "sandbox_accepted"; delivery receipts can be simulated through
 * the signed callback endpoint to exercise the full receipt workflow locally.
 */
class SandboxSmsProvider implements SmsProvider
{
    use HandlesSmsCallbacks;

    public function __construct(
        protected string $provider,
        protected array $config,
    ) {}

    public function name(): string
    {
        return 'sandbox:'.$this->provider;
    }

    public function send(string $to, string $message): SmsResult
    {
        return SmsResult::sandboxAccepted('SBX-'.strtoupper(Str::random(12)), 200, 'sandbox accepted');
    }

    /**
     * @param  array<int, array{to: string, message: string}>  $messages
     * @return array<int, SmsResult>
     */
    public function sendBulk(array $messages): array
    {
        return array_map(fn (array $message) => $this->send($message['to'], $message['message']), $messages);
    }
}
