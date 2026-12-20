<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupFileService;
use App\Services\Backup\BackupOffsiteUploader;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class DatabaseBackupCommand extends Command
{
    protected $signature = 'db:backup
        {--connection= : Database connection name (defaults to the default connection)}
        {--path= : Directory to write backups into (defaults to backup.path)}
        {--keep= : Number of backup files to retain (defaults to backup.keep)}
        {--no-encrypt : Store an unencrypted .sql/.sqlite dump even when database backup encryption is enabled}
        {--no-offsite : Skip uploading the backup to the configured off-site disk}';

    protected $description = 'Create an encrypted, checksummed database backup, optionally copy it off-site, and prune backups beyond the retention limit';

    public function handle(BackupFileService $service, BackupOffsiteUploader $offsite): int
    {
        $connectionName = $this->option('connection') ?: config('database.default');
        $connection = DB::connection($connectionName);
        $driver = $connection->getDriverName();

        $directory = $this->option('path') ?: config('backup.path', storage_path('app/backups'));
        $keepOption = $this->option('keep');
        $keep = $keepOption !== null
            ? (int) $keepOption
            : (int) config('backup.keep', 7);
        $encrypt = ! $this->option('no-encrypt') && (bool) config('backup.encrypt', true);

        if ($keep < 1) {
            $this->error('The --keep option must be at least 1.');

            return self::FAILURE;
        }

        $extension = match ($driver) {
            'mysql', 'mariadb' => 'sql',
            'sqlite' => 'sqlite',
            default => null,
        };

        if ($extension === null) {
            $this->error("Unsupported database driver for backup: {$driver}");

            return self::FAILURE;
        }

        File::ensureDirectoryExists($directory);

        $destination = $this->destinationPath($directory, $encrypt ? $extension.'.enc' : $extension);
        $tempDump = null;

        try {
            $dumpTarget = $destination;

            if ($encrypt) {
                $tempDump = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'.iems-db-'.bin2hex(random_bytes(8)).'.tmp.'.$extension;
                $dumpTarget = $tempDump;
            }

            if ($driver === 'sqlite') {
                $this->backupSqlite($connection, $dumpTarget);
            } else {
                $this->backupMysql($connection, $dumpTarget);
            }

            if ($encrypt) {
                if (! File::exists($dumpTarget) || File::size($dumpTarget) === 0) {
                    throw new \RuntimeException('Database dump file was not created or is empty.');
                }

                $service->encryptFile($dumpTarget, $destination);

                if (! File::exists($destination) || File::size($destination) === 0) {
                    throw new \RuntimeException('Encrypted database backup was not created or is empty.');
                }
            }

            $checksum = $service->writeChecksum($destination);
        } catch (\Throwable $e) {
            File::delete($destination);
            File::delete($destination.'.sha256');
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if ($tempDump !== null && File::exists($tempDump)) {
                File::delete($tempDump);
            }
        }

        $size = File::size($destination);
        $pruned = $this->prune($directory, $keep);

        Audit::log(
            'system.backup_created',
            null,
            "Database backup created for connection {$connectionName}",
            new: [
                'file' => basename($destination),
                'size' => $size,
                'sha256' => $checksum,
                'encrypted' => $encrypt,
            ],
        );

        $this->info('Backup created: '.$destination.' ('.number_format($size).' bytes, '.($encrypt ? 'encrypted' : 'unencrypted').')');
        $this->line("SHA-256: {$checksum}");

        if ($pruned > 0) {
            $this->line("Pruned {$pruned} old backup(s), keeping {$keep}.");
        }

        $disk = $offsite->configuredDisk();

        if ($disk !== '' && ! $this->option('no-offsite')) {
            try {
                $remoteArchive = $offsite->upload($destination, (string) config('backup.offsite.database_path', 'backups/database'));
            } catch (\Throwable $exception) {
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
                'system.backup_uploaded',
                null,
                "Database backup uploaded to off-site disk {$disk}",
                new: ['file' => basename($destination), 'disk' => $disk, 'remote' => $remoteArchive],
            );

            $this->info("Uploaded to disk {$disk}: {$remoteArchive}");
        }

        return self::SUCCESS;
    }

    protected function destinationPath(string $directory, string $extension): string
    {
        $directory = rtrim($directory, DIRECTORY_SEPARATOR);
        $stamp = Carbon::now()->format('Ymd_His');
        $destination = $directory.DIRECTORY_SEPARATOR."iems-{$stamp}.{$extension}";

        if (File::exists($destination)) {
            $suffix = substr(md5((string) microtime(true)), 0, 6);
            $destination = $directory.DIRECTORY_SEPARATOR."iems-{$stamp}_{$suffix}.{$extension}";
        }

        return $destination;
    }

    protected function backupSqlite(Connection $connection, string $destination): void
    {
        $database = $connection->getConfig('database');

        if (! is_string($database) || $database === '' || $database === ':memory:') {
            throw new \RuntimeException('In-memory SQLite databases cannot be backed up to disk.');
        }

        if (! File::exists($database)) {
            throw new \RuntimeException("SQLite database file not found: {$database}");
        }

        // VACUUM INTO produces a consistent, compact copy including committed data.
        $escaped = str_replace("'", "''", $destination);
        $connection->statement("VACUUM INTO '{$escaped}'");

        if (! File::exists($destination) || File::size($destination) === 0) {
            throw new \RuntimeException('SQLite backup file was not created or is empty.');
        }
    }

    protected function backupMysql(Connection $connection, string $destination): void
    {
        $config = $connection->getConfig();
        $binary = (string) config('backup.mysqldump_binary', 'mysqldump');

        $arguments = [
            $binary,
            '--single-transaction',
            '--routines',
            '--triggers',
            '--default-character-set=utf8mb4',
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? '3306'),
            '--user='.($config['username'] ?? 'root'),
            '--result-file='.$destination,
        ];

        if (! empty($config['unix_socket'])) {
            $arguments[] = '--socket='.$config['unix_socket'];
        }

        $arguments[] = (string) ($config['database'] ?? '');

        $environment = [];

        if ((string) ($config['password'] ?? '') !== '') {
            // Avoid exposing the password on the command line.
            $environment['MYSQL_PWD'] = (string) $config['password'];
        }

        $process = new Process(
            $arguments,
            base_path(),
            $environment === [] ? null : $environment,
            null,
            600,
        );

        $process->run();

        if (! $process->isSuccessful()) {
            $message = trim($process->getErrorOutput());
            throw new \RuntimeException($message !== '' ? $message : 'mysqldump exited with code '.$process->getExitCode());
        }

        if (! File::exists($destination) || File::size($destination) === 0) {
            throw new \RuntimeException('Database dump file was not created or is empty.');
        }
    }

    protected function prune(string $directory, int $keep): int
    {
        $backups = collect(File::files($directory))
            ->filter(fn ($file) => $this->isDatabaseBackup($file->getFilename()))
            ->sortByDesc(fn ($file) => sprintf('%010d-%s', $file->getMTime(), $file->getFilename()))
            ->values();

        $stale = $backups->slice($keep);

        foreach ($stale as $file) {
            File::delete($file->getPathname());
            File::delete($file->getPathname().'.sha256');
        }

        return $stale->count();
    }

    protected function isDatabaseBackup(string $filename): bool
    {
        return str_starts_with($filename, 'iems-')
            && ! str_ends_with($filename, '.sha256')
            && preg_match('/\.(sql|sqlite)(\.enc)?$/', $filename) === 1;
    }
}
