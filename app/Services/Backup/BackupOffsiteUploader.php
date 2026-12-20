<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class BackupOffsiteUploader
{
    public function configuredDisk(): string
    {
        return trim((string) config('backup.offsite.disk', ''));
    }

    /**
     * Upload a local backup archive and its checksum sidecar to the configured disk.
     *
     * @return string The remote archive path on the configured disk.
     */
    public function upload(string $localArchive, string $directory): string
    {
        $disk = $this->configuredDisk();

        if ($disk === '') {
            throw new RuntimeException('No off-site backup disk is configured.');
        }

        if (! is_file($localArchive)) {
            throw new RuntimeException("Local backup file not found: {$localArchive}");
        }

        $sidecar = $localArchive.'.sha256';

        if (! is_file($sidecar)) {
            throw new RuntimeException("Local backup checksum sidecar not found: {$sidecar}");
        }

        $prefix = trim(str_replace('\\', '/', $directory), '/');
        $remoteArchive = ($prefix !== '' ? $prefix.'/' : '').basename($localArchive);
        $remoteSidecar = $remoteArchive.'.sha256';
        $archiveUploaded = false;

        try {
            $stream = fopen($localArchive, 'rb');

            if ($stream === false) {
                throw new RuntimeException('Unable to open the local backup for upload.');
            }

            try {
                $archiveUploaded = Storage::disk($disk)->put($remoteArchive, $stream) === true;
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (! $archiveUploaded) {
                throw new RuntimeException("Unable to upload backup archive to disk {$disk}.");
            }

            $sidecarContents = file_get_contents($sidecar);

            if ($sidecarContents === false || Storage::disk($disk)->put($remoteSidecar, $sidecarContents) !== true) {
                throw new RuntimeException("Unable to upload checksum sidecar to disk {$disk}.");
            }
        } catch (Throwable $exception) {
            if ($archiveUploaded) {
                try {
                    Storage::disk($disk)->delete([$remoteArchive, $remoteSidecar]);
                } catch (Throwable) {
                    // Preserve the original upload failure.
                }
            }

            throw $exception;
        }

        return $remoteArchive;
    }
}
