<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Backup directory
    |--------------------------------------------------------------------------
    |
    | Directory where database backups created by `php artisan db:backup` are
    | stored. Keep this outside the `public/` directory: backups contain PII
    | and financial records.
    |
    */

    'path' => env('BACKUP_PATH', storage_path('app/backups')),

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Number of backup files kept after each `db:backup` run. Older files with
    | the `iems-` prefix are pruned. Use 0 or a negative value only if you
    | disable retention intentionally; the command validates a minimum of 1.
    |
    */

    'keep' => (int) env('BACKUP_KEEP', 7),

    /*
    |--------------------------------------------------------------------------
    | MySQL/MariaDB dump binary
    |--------------------------------------------------------------------------
    |
    | Path or name of `mysqldump`. On Windows/XAMPP add `C:\xampp\mysql\bin`
    | to PATH or set DB_DUMP_BINARY to the full path of `mysqldump.exe`.
    |
    */

    'mysqldump_binary' => env('DB_DUMP_BINARY', 'mysqldump'),

    /*
    |--------------------------------------------------------------------------
    | File archives (uploads and .env)
    |--------------------------------------------------------------------------
    |
    | `php artisan backup:files` archives the configured paths. Archives are
    | encrypted with BACKUP_ENCRYPTION_KEY (or APP_KEY when unset) and a
    | .sha256 checksum sidecar is written next to every archive.
    |
    */

    'files' => [
        'path' => env('BACKUP_FILES_PATH', storage_path('app/backups/files')),
        'keep' => (int) env('BACKUP_FILES_KEEP', 7),
        'include' => ['storage/app/private', 'storage/app/public', '.env'],
        'encrypt' => filter_var(env('BACKUP_FILES_ENCRYPT', true), FILTER_VALIDATE_BOOL),
        'key' => env('BACKUP_ENCRYPTION_KEY', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Optional off-site copies
    |--------------------------------------------------------------------------
    |
    | Set BACKUP_OFFSITE_DISK to any configured filesystem disk (for example
    | "s3") to upload each files archive and its checksum sidecar after a
    | successful local backup. Leave empty to keep backups local only.
    |
    */

    'offsite' => [
        'disk' => env('BACKUP_OFFSITE_DISK', ''),
        'path' => env('BACKUP_OFFSITE_PATH', 'backups/files'),
    ],

];
