<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Support\Audit;
use Illuminate\Console\Command;

class AuditPruneCommand extends Command
{
    protected $signature = 'audit:prune
        {--days= : Retention window in days (defaults to config/audit.php)}
        {--dry-run : Report how many entries would be pruned without deleting}
        {--force : Allow a retention window shorter than the configured minimum}';

    protected $description = 'Prune audit log entries older than the retention window (the prune itself is audited)';

    public function handle(): int
    {
        $days = $this->option('days') !== null
            ? (int) $this->option('days')
            : (int) config('audit.retention_days', 365);
        $minimum = (int) config('audit.minimum_retention_days', 30);

        if ($days < 1) {
            $this->error('The retention window must be at least one day.');

            return self::FAILURE;
        }

        if ($days < $minimum && ! $this->option('force')) {
            $this->error("Refusing to prune with a {$days}-day window; the configured minimum is {$minimum} days. Use --force to override.");

            return self::FAILURE;
        }

        $cutoff = now()->subDays($days)->startOfDay();
        $count = AuditLog::query()->where('created_at', '<', $cutoff)->count();

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$count} audit entries older than {$cutoff->toDateTimeString()} would be pruned (retention {$days} days).");

            return self::SUCCESS;
        }

        $deleted = 0;

        do {
            $batch = AuditLog::query()
                ->where('created_at', '<', $cutoff)
                ->limit(1000)
                ->delete();
            $deleted += $batch;
        } while ($batch > 0);

        Audit::log(
            'system.audit_pruned',
            null,
            "Pruned {$deleted} audit entries older than {$cutoff->toDateTimeString()} (retention {$days} days)",
            [],
            [
                'cutoff' => $cutoff->toIso8601String(),
                'retention_days' => $days,
                'deleted' => $deleted,
            ],
        );

        $this->info("Pruned {$deleted} audit entries older than {$cutoff->toDateTimeString()} (retention {$days} days).");

        return self::SUCCESS;
    }
}
