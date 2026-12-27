<?php

namespace App\Jobs;

use App\Services\PdfExportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GeneratePdfExportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $exportId) {}

    public function handle(PdfExportService $exports): void
    {
        $exports->generate($this->exportId);
    }

    public function failed(?Throwable $exception): void
    {
        app(PdfExportService::class)->markFailed(
            $this->exportId,
            $exception,
            'The PDF export job failed or timed out before completion.',
        );
    }
}
