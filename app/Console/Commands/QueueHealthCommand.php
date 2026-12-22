<?php

namespace App\Console\Commands;

use App\Services\Queue\QueueHealthService;
use DateTimeInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class QueueHealthCommand extends Command
{
    protected $signature = 'queue:health
        {--json : Output the health report as JSON}
        {--pending-minutes=15 : Warn when the oldest ready job has waited longer than this}
        {--failed-threshold=1 : Warn when at least this many failed jobs are recorded}
        {--fail-on-warning : Return a failure exit code when any warning is present}';

    protected $description = 'Report configured queue health, stale/reserved jobs and failed jobs without running or changing jobs';

    public function handle(QueueHealthService $queue): int
    {
        $pendingMinutes = (int) $this->option('pending-minutes');
        $failedThreshold = (int) $this->option('failed-threshold');

        if ($pendingMinutes < 0) {
            $this->error('The --pending-minutes option must be zero or greater.');

            return self::FAILURE;
        }

        if ($failedThreshold < 0) {
            $this->error('The --failed-threshold option must be zero or greater.');

            return self::FAILURE;
        }

        $summary = $queue->summary();
        $warnings = $this->warnings($summary, $pendingMinutes, $failedThreshold);

        if ($warnings !== []) {
            Log::warning('Queue health check reported warnings.', [
                'connection' => $summary['connection'],
                'driver' => $summary['driver'],
                'queue' => $summary['queue'],
                'warnings' => array_map(fn (array $warning): string => $warning['code'], $warnings),
            ]);
        }

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'healthy' => $warnings === [],
                'summary' => $this->presentSummary($summary),
                'warnings' => $warnings,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } else {
            $this->renderText($summary, $warnings);
        }

        return $warnings !== [] && (bool) $this->option('fail-on-warning')
            ? self::FAILURE
            : self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<array{code: string, message: string}>
     */
    protected function warnings(array $summary, int $pendingMinutes, int $failedThreshold): array
    {
        $warnings = [];
        $now = now();

        if (! $summary['database_queue']) {
            $warnings[] = [
                'code' => 'queue_not_monitorable',
                'message' => "The configured queue connection [{$summary['connection']}] uses the [{$summary['driver']}] driver; pending/reserved/delayed counts are only available for the database queue.",
            ];
        } else {
            $pending = (int) ($summary['pending'] ?? 0);
            $oldestPending = $summary['oldest_pending_at'];

            if ($pending > 0 && $oldestPending instanceof DateTimeInterface && $oldestPending->lt($now->copy()->subMinutes($pendingMinutes))) {
                $waited = (int) $oldestPending->diffInMinutes($now);
                $warnings[] = [
                    'code' => 'pending_jobs_stale',
                    'message' => "{$pending} ready pending job(s); the oldest has waited {$waited} minute(s), above the {$pendingMinutes}-minute threshold.",
                ];
            }

            $reserved = (int) ($summary['reserved'] ?? 0);
            $oldestReserved = $summary['oldest_reserved_at'];
            $retryAfter = (int) ($summary['retry_after'] ?? 0);

            if ($reserved > 0 && $oldestReserved instanceof DateTimeInterface && $retryAfter > 0 && $oldestReserved->lt($now->copy()->subSeconds($retryAfter))) {
                $waited = (int) $oldestReserved->diffInSeconds($now);
                $warnings[] = [
                    'code' => 'reserved_jobs_stuck',
                    'message' => "{$reserved} reserved job(s); the oldest reservation is {$waited} second(s) old, beyond the {$retryAfter}-second retry window. Check that a queue worker is running.",
                ];
            }
        }

        if (! $summary['failed_monitorable']) {
            $warnings[] = [
                'code' => 'failed_jobs_not_monitorable',
                'message' => "Failed jobs cannot be inspected because the configured failed-job driver is [{$summary['failed_driver']}].",
            ];
        } elseif ($failedThreshold > 0 && (int) ($summary['failed'] ?? 0) >= $failedThreshold) {
            $warnings[] = [
                'code' => 'failed_jobs_present',
                'message' => "{$summary['failed']} failed job(s) are recorded (threshold {$failedThreshold}). Review Platform > Queue health.",
            ];
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    protected function presentSummary(array $summary): array
    {
        foreach (['oldest_pending_at', 'oldest_reserved_at', 'latest_failed_at'] as $key) {
            $summary[$key] = $summary[$key] instanceof DateTimeInterface
                ? $summary[$key]->format(DATE_ATOM)
                : null;
        }

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  list<array{code: string, message: string}>  $warnings
     */
    protected function renderText(array $summary, array $warnings): void
    {
        $this->line("Queue connection: {$summary['connection']} ({$summary['driver']}), queue {$summary['queue']}");

        if ($summary['database_queue']) {
            $oldestPending = $summary['oldest_pending_at'] instanceof DateTimeInterface
                ? $summary['oldest_pending_at']->format(DATE_ATOM)
                : 'n/a';
            $oldestReserved = $summary['oldest_reserved_at'] instanceof DateTimeInterface
                ? $summary['oldest_reserved_at']->format(DATE_ATOM)
                : 'n/a';

            $this->line("Pending: {$summary['pending']} (oldest {$oldestPending}); reserved: {$summary['reserved']} (oldest {$oldestReserved}); delayed: {$summary['delayed']}");
        } else {
            $this->line('Pending/reserved/delayed counts: n/a (database queue only)');
        }

        if ($summary['failed_monitorable']) {
            $latestFailed = $summary['latest_failed_at'] instanceof DateTimeInterface
                ? $summary['latest_failed_at']->format(DATE_ATOM)
                : 'n/a';

            $this->line("Failed: {$summary['failed']} (latest {$latestFailed})");
        } else {
            $this->line("Failed: n/a (driver {$summary['failed_driver']})");
        }

        foreach ($warnings as $warning) {
            $this->warn("WARNING [{$warning['code']}] {$warning['message']}");
        }

        if ($warnings === []) {
            $this->info('Queue health check passed with no warnings.');

            return;
        }

        $this->warn(count($warnings).' warning(s) reported. No queue state was changed.');
    }
}
