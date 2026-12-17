<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupFileService;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

class FilesBackupCommand extends Command
{
    protected $signature = 'backup:files
        {--path= : Directory to write file archives into (defaults to backup.files.path)}
        {--keep= : Number of archives to retain (defaults to backup.files.keep)}
        {--include=* : Paths (relative to project root or absolute) to archive; defaults to backup.files.include}
        {--no-encrypt : Store an unencrypted .zip archive even when encryption is enabled}
        {--no-offsite : Skip uploading the archive to the configured off-site disk}';

    protected $description = 'Archive uploads and .env into an encrypted, checksummed backup and optionally copy it off-site';

    public function handle(BackupFileService $service): int
    {
        $directory = $this->option('path') ?: config('backup.files.path', storage_path('app/backups/files'));
        $keep = $this->option('keep') !== null
            ? (int) $this->option('keep')
            : (int) config('backup.files.keep', 7);

        if ($keep < 1) {
            $this->error('The --keep option must be at least 1.');

            return self::FAILURE;
        }

        $encrypt = ! $this->option('no-encrypt') && (bool) config('backup.files.encrypt', true);

        $includeOption = array_values(array_filter(
            (array) $this->option('include'),
            fn ($value) => trim((string) $value) !== '',
        ));

        $includePaths = $includeOption !== []
            ? $includeOption
            : (array) config('backup.files.include', ['storage/app/private', 'storage/app/public', '.env']);

        $resolved = [];

        foreach ($includePaths as $include) {
            $path = $this->resolveIncludePath((string) $include);

            if ($path !== null) {
                $resolved[$path] = $this->entryNameFor($path);
            }
        }

        if ($resolved === []) {
            $this->error('No files or directories matched the backup include list.');

            return self::FAILURE;
        }

        File::ensureDirectoryExists($directory);
        $directory = rtrim($directory, DIRECTORY_SEPARATOR);

        $stamp = Carbon::now()->format('Ymd_His');
        $baseName = "iems-files-{$stamp}";
        $tempZip = $directory.DIRECTORY_SEPARATOR.'.'.$baseName.'_'.bin2hex(random_bytes(4)).'.tmp.zip';

        try {
            $filesAdded = $this->buildZip($service, $tempZip, $resolved, $directory);

            if ($filesAdded === 0) {
                throw new RuntimeException('No files were found to archive.');
            }

            $destination = $this->availableDestination($directory, $baseName, $encrypt ? 'zip.enc' : 'zip');

            if ($encrypt) {
                $service->encryptFile($tempZip, $destination);
            } elseif (! @rename($tempZip, $destination)) {
                if (! @copy($tempZip, $destination)) {
                    throw new RuntimeException("Unable to move the archive into place: {$destination}");
                }
            }

            $service->withZip($destination, fn (ZipArchive $zip) => $zip->numFiles);
            $checksum = $service->writeChecksum($destination);
        } catch (Throwable $exception) {
            if (File::exists($tempZip)) {
                File::delete($tempZip);
            }

            if (isset($destination) && File::exists($destination)) {
                File::delete($destination);
                File::delete($destination.'.sha256');
            }

            $this->error('Files backup failed: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            if (File::exists($tempZip)) {
                File::delete($tempZip);
            }
        }

        $size = File::size($destination);
        $pruned = $this->prune($directory, $keep);

        Audit::log(
            'system.files_backup_created',
            null,
            'Files backup archive created',
            new: [
                'file' => basename($destination),
                'size' => $size,
                'sha256' => $checksum,
                'encrypted' => $encrypt,
                'files' => $filesAdded,
            ],
        );

        $this->info("Files backup created: {$destination} ({$filesAdded} files, ".number_format($size).' bytes, '.($encrypt ? 'encrypted' : 'unencrypted').')');
        $this->line("SHA-256: {$checksum}");

        if ($pruned > 0) {
            $this->line("Pruned {$pruned} old file archive(s), keeping {$keep}.");
        }

        $disk = trim((string) config('backup.offsite.disk', ''));

        if ($disk !== '' && ! $this->option('no-offsite')) {
            $prefix = trim((string) config('backup.offsite.path', 'backups/files'), '/');
            $remoteArchive = ($prefix !== '' ? $prefix.'/' : '').basename($destination);

            try {
                $stream = fopen($destination, 'rb');

                if ($stream === false) {
                    throw new RuntimeException('Unable to open the local archive for upload.');
                }

                try {
                    Storage::disk($disk)->put($remoteArchive, $stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }

                Storage::disk($disk)->put($remoteArchive.'.sha256', (string) file_get_contents($destination.'.sha256'));
            } catch (Throwable $exception) {
                Audit::log(
                    'system.backup_offsite_failed',
                    null,
                    "Off-site upload to disk {$disk} failed",
                    new: ['file' => basename($destination), 'error' => $exception->getMessage()],
                );

                $this->error("Off-site upload failed: {$exception->getMessage()}");

                return self::FAILURE;
            }

            Audit::log(
                'system.files_backup_uploaded',
                null,
                "Files backup uploaded to off-site disk {$disk}",
                new: ['file' => basename($destination), 'disk' => $disk, 'remote' => $remoteArchive],
            );

            $this->info("Uploaded to disk {$disk}: {$remoteArchive}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $resolved  absolute path => entry name
     */
    protected function buildZip(BackupFileService $service, string $zipPath, array $resolved, string $outputDirectory): int
    {
        $zip = new ZipArchive;
        $opened = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($opened !== true) {
            throw new RuntimeException('Unable to create the temporary ZIP archive.');
        }

        $filesAdded = 0;
        $excludedRoots = array_filter([
            realpath($outputDirectory) ?: $outputDirectory,
            realpath((string) config('backup.path', storage_path('app/backups'))) ?: null,
        ]);

        try {
            foreach ($resolved as $path => $entryBase) {
                if (is_file($path)) {
                    if (! $zip->addFile($path, $entryBase)) {
                        throw new RuntimeException("Unable to add file to archive: {$entryBase}");
                    }

                    $filesAdded++;

                    continue;
                }

                if (! is_dir($path)) {
                    continue;
                }

                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
                );

                foreach ($iterator as $file) {
                    if (! $file->isFile() || $file->isLink()) {
                        continue;
                    }

                    $real = $file->getRealPath();

                    if ($real === false || $this->isInsideAny($real, $excludedRoots)) {
                        continue;
                    }

                    $relative = ltrim(str_replace('\\', '/', substr($real, strlen($path))), '/');
                    $entry = trim($entryBase.'/'.$relative, '/');

                    if (! $zip->addFile($real, $entry)) {
                        throw new RuntimeException("Unable to add file to archive: {$entry}");
                    }

                    $filesAdded++;
                }
            }
        } finally {
            $zip->close();
        }

        if (! is_file($zipPath)) {
            throw new RuntimeException('The temporary ZIP archive was not created.');
        }

        $service->withZip($zipPath, fn (ZipArchive $check) => $check->numFiles);

        return $filesAdded;
    }

    /**
     * @param  array<int, string>  $roots
     */
    protected function isInsideAny(string $path, array $roots): bool
    {
        foreach ($roots as $root) {
            $root = rtrim(str_replace('\\', '/', $root), '/');

            if ($root !== '' && str_starts_with(str_replace('\\', '/', $path), $root.'/')) {
                return true;
            }
        }

        return false;
    }

    protected function resolveIncludePath(string $include): ?string
    {
        $candidate = $this->isAbsolutePath($include) ? $include : base_path($include);
        $real = realpath($candidate);

        return $real === false ? null : $real;
    }

    protected function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\\\')
            || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1;
    }

    protected function entryNameFor(string $path): string
    {
        $normalizedPath = str_replace('\\', '/', $path);
        $normalizedBase = rtrim(str_replace('\\', '/', base_path()), '/');

        if (str_starts_with($normalizedPath, $normalizedBase.'/')) {
            return trim(substr($normalizedPath, strlen($normalizedBase) + 1), '/');
        }

        return basename($normalizedPath);
    }

    protected function availableDestination(string $directory, string $baseName, string $extension): string
    {
        $destination = $directory.DIRECTORY_SEPARATOR.$baseName.'.'.$extension;

        if (File::exists($destination)) {
            $destination = $directory.DIRECTORY_SEPARATOR.$baseName.'_'.bin2hex(random_bytes(3)).'.'.$extension;
        }

        return $destination;
    }

    protected function prune(string $directory, int $keep): int
    {
        $archives = collect(File::files($directory))
            ->filter(fn ($file) => str_starts_with($file->getFilename(), 'iems-files-')
                && ! str_ends_with($file->getFilename(), '.sha256')
                && ! str_contains($file->getFilename(), '.tmp.')
                && (str_ends_with($file->getFilename(), '.zip') || str_ends_with($file->getFilename(), '.zip.enc')))
            ->sortByDesc(fn ($file) => sprintf('%010d-%s', $file->getMTime(), $file->getFilename()))
            ->values();

        $stale = $archives->slice($keep);

        foreach ($stale as $file) {
            File::delete($file->getPathname());
            File::delete($file->getPathname().'.sha256');
        }

        return $stale->count();
    }
}
