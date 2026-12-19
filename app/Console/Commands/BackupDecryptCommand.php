<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupFileService;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

class BackupDecryptCommand extends Command
{
    protected $signature = 'backup:decrypt
        {file : Path to an encrypted IEMS backup (.enc database dump or files archive)}
        {--output= : Destination path for the decrypted file (required)}
        {--force : Overwrite an existing output file}';

    protected $description = 'Verify and decrypt an encrypted IEMS backup to a chosen path for restoration or drills';

    public function handle(BackupFileService $service): int
    {
        $archive = (string) $this->argument('file');
        $outputOption = trim((string) $this->option('output'));

        if ($outputOption === '') {
            $this->error('Provide --output=FILE. Decrypted backups are never written automatically.');

            return self::FAILURE;
        }

        if (! File::isFile($archive)) {
            $this->error("Backup archive not found: {$archive}");

            return self::FAILURE;
        }

        if (! $service->isEncrypted($archive)) {
            $this->error('The file is not a recognized encrypted IEMS backup (missing IEMSENC1/IEMSENC2 header).');

            return self::FAILURE;
        }

        $output = rtrim($outputOption, '\\/');

        if ($output === '' || File::isDirectory($output)) {
            $this->error('Provide a file path for --output, not a directory.');

            return self::FAILURE;
        }

        if (File::exists($output) && realpath($output) === realpath($archive)) {
            $this->error('The output path must differ from the encrypted backup file.');

            return self::FAILURE;
        }

        if (File::exists($output) && ! $this->option('force')) {
            $this->error("Output file already exists: {$output}. Use --force to overwrite.");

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

        $temp = null;

        try {
            $temp = $service->decryptToTemp($archive);
            $directory = dirname($output);

            if ($directory !== '' && $directory !== '.' && ! File::isDirectory($directory)) {
                File::ensureDirectoryExists($directory);
            }

            if (! File::copy($temp, $output)) {
                throw new \RuntimeException("Unable to write decrypted backup to: {$output}");
            }
        } catch (Throwable $exception) {
            $this->error('Decryption failed: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            if ($temp !== null && is_file($temp)) {
                @unlink($temp);
            }
        }

        $size = File::size($output);

        Audit::log(
            'system.backup_decrypted',
            null,
            'Encrypted backup decrypted to a chosen output path',
            new: [
                'file' => basename($archive),
                'output' => $output,
                'size' => $size,
            ],
        );

        $this->info("Decrypted backup written: {$output} ({$size} bytes).");

        return self::SUCCESS;
    }
}
