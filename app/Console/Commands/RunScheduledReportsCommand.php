<?php

namespace App\Console\Commands;

use App\Models\ReportDefinition;
use App\Models\School;
use App\Services\ReportBuilderService;
use App\Services\ReportDeliveryService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

class RunScheduledReportsCommand extends Command
{
    protected $signature = 'reports:run-scheduled
        {--school= : School ID or code (defaults to all schools)}
        {--dry-run : List due saved reports without writing snapshots or delivering them}';

    protected $description = 'Generate local snapshots in each definition\'s format (CSV, XLSX, PDF or HTML) for due saved reports and deliver them when email/off-site delivery is configured';

    public function handle(ReportBuilderService $builder, ReportDeliveryService $delivery): int
    {
        $schoolOption = $this->option('school');

        if ($schoolOption !== null && $schoolOption !== '') {
            $option = trim((string) $schoolOption);
            $school = ctype_digit($option)
                ? School::query()->find((int) $option)
                : School::query()->whereRaw('UPPER(code) = ?', [strtoupper($option)])->first();

            if (! $school) {
                $this->error("School not found: {$option}");

                return self::FAILURE;
            }

            $schools = collect([$school]);
        } else {
            $schools = School::query()->orderBy('id')->get();
        }

        $dryRun = (bool) $this->option('dry-run');
        $now = Carbon::now();
        $rows = [];
        $due = 0;
        $generated = 0;
        $failed = 0;
        $deliveryCompleted = 0;
        $deliveryFailed = 0;
        $totalRows = 0;

        foreach ($schools as $school) {
            $definitions = ReportDefinition::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->where('schedule', '!=', 'none')
                ->orderBy('id')
                ->get();

            foreach ($definitions as $definition) {
                if (! $definition->isDue($now)) {
                    continue;
                }

                $due++;

                if ($dryRun) {
                    $rows[] = [
                        $school->code,
                        $definition->name,
                        $definition->typeLabel(),
                        $definition->scheduleLabel(),
                        $definition->last_run_at?->format('Y-m-d H:i') ?? 'never',
                        $definition->deliveryLabel(),
                        'would_generate',
                    ];

                    continue;
                }

                $deliveryLabel = 'not_attempted';

                try {
                    $count = $builder->generateSnapshot($definition);
                    $generated++;
                    $totalRows += $count;
                    $action = 'generated';
                    $countLabel = (string) $count;
                    $deliveryLabel = 'local_only';

                    if ($definition->hasDelivery()) {
                        try {
                            $result = $delivery->deliver($definition);
                        } catch (Throwable $exception) {
                            $result = $delivery->markDeliveryFailed(
                                $definition,
                                trim($exception->getMessage()) ?: $exception::class,
                            );
                        }

                        if ($result !== null) {
                            $deliveryLabel = $result['status'];

                            if (in_array($result['status'], ['partial', 'failed'], true)) {
                                $deliveryFailed++;
                            } else {
                                $deliveryCompleted++;
                            }
                        }
                    }
                } catch (Throwable $exception) {
                    $builder->markSnapshotFailed($definition, $exception);
                    $failed++;
                    $action = 'failed';
                    $countLabel = '-';
                }

                $rows[] = [
                    $school->code,
                    $definition->name,
                    $definition->typeLabel(),
                    $definition->scheduleLabel(),
                    $definition->last_run_at?->format('Y-m-d H:i') ?? 'never',
                    $deliveryLabel,
                    $action,
                    $countLabel,
                ];
            }
        }

        if ($rows === []) {
            $this->info('No saved reports are due.');

            return self::SUCCESS;
        }

        $headers = $dryRun
            ? ['School', 'Report', 'Type', 'Schedule', 'Last run', 'Delivery', 'Action']
            : ['School', 'Report', 'Type', 'Schedule', 'Last run', 'Delivery', 'Action', 'Rows'];

        $this->table($headers, $rows);

        if ($dryRun) {
            $this->info("{$due} saved report(s) are due. Dry run only; no snapshots, deliveries or audits were written.");

            return self::SUCCESS;
        }

        $this->info(
            "Processed {$due} due saved report(s): {$generated} snapshot(s) generated ({$totalRows} rows), {$failed} failed; "
            ."{$deliveryCompleted} delivery(ies) accepted, {$deliveryFailed} delivery failure(s). "
            .'Manual snapshots remain local only; configured deliveries record their honest outcome.'
        );

        return ($failed > 0 || $deliveryFailed > 0) ? self::FAILURE : self::SUCCESS;
    }
}
