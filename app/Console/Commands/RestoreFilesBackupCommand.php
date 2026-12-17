<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupFileService;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;
use ZipArchive;

class RestoreFilesBackupCommand extends Command
{
    protected $signature = 'backup:restore-files
        {archive : Path to a .zip or .zip.enc files backup}
        {--target= : Destination directory for the restored files (required)}
        {--force : Overwrite existing files in the target directory}';

    protected $description = 'Verify and extract a files backup into a chosen directory for restore drills or recovery';

    public function handle(BackupFileService $service): int
    {
        $archive = (string) $this->argument('archive');
        $targetOption = trim((string) $this->option('target'));

        if ($targetOption === '') {
            $this->error('Provide --target=DIRECTORY. Files are never restored over the application root automatically.');

            return self::FAILURE;
        }

        if (! File::isFile($archive)) {
            $this->error("Backup archive not found: {$archive}");

            return self::FAILURE;
        }

        $expected = $service->expectedChecksum($archive);

        if ($expected !== null) {
            $actual = $service->sha256($archive);

            if (! hash_equals($expected, $actual)) {
                $this->error("Checksum mismatch: expected {$expected}, got {$actual}.");

                return self::FAILURE;
            }
        }

        $target = rtrim($targetOption, '\\/');
        File::ensureDirectoryExists($target);

        try {
            $restored = $service->withZip($archive, function (ZipArchive $zip) use ($target): int {
                // Entries are validated before any file is written.
                $entries = [];

                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    $normalized = $this->safeEntryName($name);

                    if ($normalized === null) {
                        throw new \RuntimeException("Unsafe path in archive: {$name}");
                    }

                    if ($normalized === '') {
                        continue;
                    }

                    $entries[] = [$name, $normalized];
                }

                if ($entries === []) {
                    throw new \RuntimeException('The archive contains no files.');
                }

                if (! $this->option('force')) {
                    foreach ($entries as [, $normalized]) {
                        if (str_ends_with($normalized, '/')) {
                            continue;
                        }

                        $destination = $target.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $normalized);

                        if (File::exists($destination)) {
                            throw new \RuntimeException("Target file already exists: {$normalized}. Use --force to overwrite.");
                        }
                    }
                }

                $count = 0;

                foreach ($entries as [$name, $normalized]) {
                    if (str_ends_with($normalized, '/')) {
                        File::ensureDirectoryExists($target.DIRECTORY_SEPARATOR.rtrim(str_replace('/', DIRECTORY_SEPARATOR, $normalized), '\\/'));

                        continue;
                    }

                    $destination = $target.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $normalized);
                    File::ensureDirectoryExists(dirname($destination));

                    $stream = $zip->getStream($name);

                    if ($stream === false) {
                        throw new \RuntimeException("Unable to read archive entry: {$name}");
                    }

                    $output = fopen($destination, 'wb');

                    if ($output === false) {
                        fclose($stream);
                        throw new \RuntimeException("Unable to write restored file: {$normalized}");
                    }

                    stream_copy_to_stream($stream, $output);
                    fclose($stream);
                    fclose($output);

                    $count++;
                }

                return $count;
            });
        } catch (Throwable $exception) {
            $this->error('Restore failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        Audit::log(
            'system.files_backup_restored',
            null,
            'Files backup restored to target directory',
            new: [
                'archive' => basename($archive),
                'target' => $target,
                'files' => $restored,
            ],
        );

        $this->info("Restored {$restored} file(s) to {$target}.");

        return self::SUCCESS;
    }

    protected function safeEntryName(string $name): ?string
    {
        $normalized = str_replace('\\', '/', $name);

        if (str_contains($normalized, "\0")) {
            return null;
        }

        if (str_starts_with($normalized, '/') || preg_match('/^[A-Za-z]:/', $normalized) === 1) {
            return null;
        }

        $isDirectory = str_ends_with($normalized, '/');
        $parts = explode('/', trim($normalized, '/'));

        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return null;
            }
        }

        $clean = implode('/', $parts);

        return $isDirectory ? $clean.'/' : $clean;
    }
}
