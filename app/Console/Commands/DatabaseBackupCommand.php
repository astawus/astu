<?php

namespace App\Console\Commands;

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
        {--keep= : Number of backup files to retain (defaults to backup.keep)}';

    protected $description = 'Create a database backup and prune backups beyond the retention limit';

    public function handle(): int
    {
        $connectionName = $this->option('connection') ?: config('database.default');
        $connection = DB::connection($connectionName);
        $driver = $connection->getDriverName();

        $directory = $this->option('path') ?: config('backup.path', storage_path('app/backups'));
        $keepOption = $this->option('keep');
        $keep = $keepOption !== null
            ? (int) $keepOption
            : (int) config('backup.keep', 7);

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

        $destination = $this->destinationPath($directory, $extension);

        try {
            if ($driver === 'sqlite') {
                $this->backupSqlite($connection, $destination);
            } else {
                $this->backupMysql($connection, $destination);
            }
        } catch (\Throwable $e) {
            File::delete($destination);
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $pruned = $this->prune($directory, $keep);

        Audit::log(
            'system.backup_created',
            null,
            "Database backup created for connection {$connectionName}",
            new: [
                'file' => basename($destination),
                'size' => File::size($destination),
            ],
        );

        $this->info('Backup created: '.$destination.' ('.number_format(File::size($destination)).' bytes)');

        if ($pruned > 0) {
            $this->line("Pruned {$pruned} old backup(s), keeping {$keep}.");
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
            ->filter(fn ($file) => str_starts_with($file->getFilename(), 'iems-')
                && in_array($file->getExtension(), ['sql', 'sqlite'], true))
            ->sortByDesc(fn ($file) => sprintf('%010d-%s', $file->getMTime(), $file->getFilename()))
            ->values();

        $stale = $backups->slice($keep);

        foreach ($stale as $file) {
            File::delete($file->getPathname());
        }

        return $stale->count();
    }
}
