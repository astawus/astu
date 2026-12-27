<?php

namespace App\Console\Commands;

use App\Services\PdfExportService;
use Illuminate\Console\Command;

class PdfExportPruneCommand extends Command
{
    protected $signature = 'pdf-exports:prune
        {--dry-run : Report how many expired exports and files would be pruned without deleting}';

    protected $description = 'Prune expired queued PDF exports and their stored files';

    public function handle(PdfExportService $exports): int
    {
        $counts = $exports->prune((bool) $this->option('dry-run'));

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$counts['records']} expired PDF export record(s) and {$counts['files']} stored file(s) would be pruned.");

            return self::SUCCESS;
        }

        $this->info("Pruned {$counts['records']} expired PDF export record(s) and {$counts['files']} stored file(s).");

        return self::SUCCESS;
    }
}
