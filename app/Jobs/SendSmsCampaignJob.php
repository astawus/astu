<?php

namespace App\Jobs;

use App\Services\Sms\SmsCampaignService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendSmsCampaignJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $campaignId) {}

    public function handle(SmsCampaignService $service): void
    {
        $service->process($this->campaignId);
    }

    public function failed(?Throwable $exception): void
    {
        app(SmsCampaignService::class)->markFailed(
            $this->campaignId,
            $exception?->getMessage() ?? 'The SMS campaign job failed unexpectedly.',
        );
    }
}
