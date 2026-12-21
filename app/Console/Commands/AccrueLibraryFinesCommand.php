<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\LibraryService;
use Illuminate\Console\Command;

class AccrueLibraryFinesCommand extends Command
{
    protected $signature = 'library:accrue-fines
        {--school= : School ID or code (defaults to all schools)}
        {--dry-run : Report accruals without creating or updating invoices}';

    protected $description = 'Accrue daily overdue library fines for titles with daily accrual enabled (never verifies payments)';

    public function handle(LibraryService $library): int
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
        $rows = [];
        $processed = 0;
        $created = 0;
        $updated = 0;
        $total = 0.0;

        foreach ($schools as $school) {
            $result = $library->accrueOverdueFines($school->id, $dryRun);
            $processed += $result['processed'];
            $created += $result['created'];
            $updated += $result['updated'];
            $total += $result['total_fine'];

            foreach ($result['rows'] as $row) {
                $rows[] = [
                    $school->code,
                    $row['loan_id'],
                    $row['barcode'],
                    $row['student'],
                    $row['days'],
                    number_format($row['previous_fine'], 2).' -> '.number_format($row['fine'], 2),
                    $row['invoice_number'] ?? '-',
                    $row['action'],
                ];
            }
        }

        if ($rows === []) {
            $this->info('No overdue library loans require fine accrual.');

            return self::SUCCESS;
        }

        $this->table(
            ['School', 'Loan', 'Copy', 'Student', 'Overdue days', 'Fine (ETB)', 'Invoice', 'Action'],
            $rows,
        );

        $suffix = $dryRun ? ' (dry run; no invoices or audits written)' : '';

        if ($dryRun) {
            $wouldCreate = collect($rows)->where(7, 'would_create')->count();
            $wouldUpdate = collect($rows)->where(7, 'would_update')->count();
            $summary = "Processed {$processed} overdue loan(s): {$wouldCreate} would create, {$wouldUpdate} would update invoice(s), ";
        } else {
            $summary = "Processed {$processed} overdue loan(s): {$created} new invoice(s), {$updated} updated invoice(s), ";
        }

        $this->info(
            $summary.number_format($total, 2)." ETB total{$suffix}. Payments remain pending until finance verifies them."
        );

        return self::SUCCESS;
    }
}
