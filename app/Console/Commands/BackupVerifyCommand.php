<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupFileService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;
use ZipArchive;

class BackupVerifyCommand extends Command
{
    protected $signature = 'backup:verify
        {file : Path to a backup archive (.sql, .sqlite, .zip or .zip.enc)}
        {--checksum : Fail if no .sha256 sidecar is present}';

    protected $description = 'Verify a backup checksum sidecar and confirm the archive is readable';

    public function handle(BackupFileService $service): int
    {
        $file = (string) $this->argument('file');

        if (! File::isFile($file)) {
            $this->error("Backup file not found: {$file}");

            return self::FAILURE;
        }

        $sidecarExpected = $service->expectedChecksum($file);

        if ($sidecarExpected !== null) {
            $actual = $service->sha256($file);

            if (! hash_equals($sidecarExpected, $actual)) {
                $this->error("Checksum mismatch: expected {$sidecarExpected}, got {$actual}.");

                return self::FAILURE;
            }

            $this->info("Checksum OK: sha256 {$actual}");
        } elseif ($this->option('checksum')) {
            $this->error('No valid .sha256 checksum sidecar was found for this backup.');

            return self::FAILURE;
        } else {
            $this->line('No checksum sidecar found; verifying archive readability only.');
        }

        $size = File::size($file);

        if ($size === 0) {
            $this->error('The backup file is empty.');

            return self::FAILURE;
        }

        $name = strtolower(basename($file));

        if (str_ends_with($name, '.sql') || str_ends_with($name, '.sqlite')) {
            $this->info("Database backup OK: {$size} bytes.");

            return self::SUCCESS;
        }

        if (str_ends_with($name, '.zip') || str_ends_with($name, '.zip.enc') || $service->isEncrypted($file)) {
            try {
                $count = $service->withZip($file, fn (ZipArchive $zip) => $zip->numFiles);
            } catch (Throwable $exception) {
                $this->error('Archive verification failed: '.$exception->getMessage());

                return self::FAILURE;
            }

            if ($count < 1) {
                $this->error('The archive contains no entries.');

                return self::FAILURE;
            }

            $this->info("Files backup OK: {$count} entries, {$size} bytes.");

            return self::SUCCESS;
        }

        $this->error('Unsupported backup file type. Expected .sql, .sqlite, .zip or .zip.enc.');

        return self::FAILURE;
    }
}
