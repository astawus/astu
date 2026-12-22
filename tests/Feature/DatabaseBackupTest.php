<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\Backup\BackupFileService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected string $tempDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'iems-backup-test-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->tempDirectory);

        config([
            'backup.encrypt' => true,
            'backup.files.key' => 'test-backup-secret',
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('backup_sqlite');

        if (isset($this->tempDirectory) && File::isDirectory($this->tempDirectory)) {
            File::deleteDirectory($this->tempDirectory);
        }

        parent::tearDown();
    }

    protected function makeSqliteConnection(string $sourcePath): void
    {
        if (! File::exists($sourcePath)) {
            File::put($sourcePath, '');
        }

        config([
            'database.connections.backup_sqlite' => [
                'driver' => 'sqlite',
                'database' => $sourcePath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('backup_sqlite');

        DB::connection('backup_sqlite')->statement('CREATE TABLE sample (id INTEGER PRIMARY KEY, name TEXT)');
        DB::connection('backup_sqlite')->table('sample')->insert(['name' => 'Ada']);
    }

    public function test_sqlite_database_is_backed_up_encrypted_with_checksum_and_decrypts_for_restore(): void
    {
        $source = $this->tempDirectory.DIRECTORY_SEPARATOR.'source.sqlite';
        $this->makeSqliteConnection($source);

        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';

        $this->artisan('db:backup', [
            '--connection' => 'backup_sqlite',
            '--path' => $backupDirectory,
            '--keep' => 2,
        ])
            ->expectsOutputToContain('Backup created:')
            ->expectsOutputToContain('encrypted')
            ->expectsOutputToContain('SHA-256:')
            ->assertSuccessful();

        $files = glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite.enc') ?: [];
        $this->assertCount(1, $files);
        $backup = $files[0];
        $this->assertGreaterThan(0, filesize($backup));
        $this->assertSame([], glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite') ?: []);
        $this->assertSame([], glob($backupDirectory.DIRECTORY_SEPARATOR.'.iems-db-*') ?: []);

        $this->assertSame('IEMSENC2', file_get_contents($backup, false, null, 0, 8));
        $this->assertStringNotContainsString('SQLite format 3', (string) file_get_contents($backup));
        $this->assertFileExists($backup.'.sha256');

        $hash = hash_file('sha256', $backup);
        $this->assertStringStartsWith($hash, (string) file_get_contents($backup.'.sha256'));

        $audit = AuditLog::query()->where('action', 'system.backup_created')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame(basename($backup), $audit->new_values['file']);
        $this->assertSame($hash, $audit->new_values['sha256']);
        $this->assertTrue($audit->new_values['encrypted']);

        $this->artisan('backup:verify', ['file' => $backup, '--checksum' => true])
            ->expectsOutputToContain('Checksum OK')
            ->expectsOutputToContain('Database backup OK')
            ->expectsOutputToContain('encrypted')
            ->assertSuccessful();

        $output = $backupDirectory.DIRECTORY_SEPARATOR.'decrypted.sqlite';

        $this->artisan('backup:decrypt', ['file' => $backup, '--output' => $output])
            ->expectsOutputToContain('Decrypted backup written:')
            ->assertSuccessful();

        $this->assertFileExists($output);
        $this->assertSame('SQLite format 3', file_get_contents($output, false, null, 0, 15));

        $pdo = new PDO('sqlite:'.$output);
        $this->assertSame('Ada', $pdo->query('SELECT name FROM sample WHERE id = 1')->fetchColumn());
        $this->assertSame('ok', strtolower((string) $pdo->query('PRAGMA integrity_check')->fetchColumn()));
        $this->assertDatabaseHas('audit_logs', ['action' => 'system.backup_decrypted']);

        File::put($output, 'existing decrypted file');

        $this->artisan('backup:decrypt', ['file' => $backup, '--output' => $output])
            ->expectsOutputToContain('Output file already exists')
            ->assertFailed();

        $this->assertSame('existing decrypted file', file_get_contents($output));

        $this->artisan('backup:decrypt', ['file' => $backup, '--output' => $output, '--force' => true])
            ->assertSuccessful();

        $this->assertSame('SQLite format 3', file_get_contents($output, false, null, 0, 15));
    }

    public function test_plain_database_backup_is_written_with_no_encrypt_or_disabled_config(): void
    {
        $source = $this->tempDirectory.DIRECTORY_SEPARATOR.'source.sqlite';
        $this->makeSqliteConnection($source);

        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';

        $this->artisan('db:backup', [
            '--connection' => 'backup_sqlite',
            '--path' => $backupDirectory,
            '--keep' => 5,
            '--no-encrypt' => true,
        ])
            ->expectsOutputToContain('unencrypted')
            ->assertSuccessful();

        $files = glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite') ?: [];
        $this->assertCount(1, $files);
        $this->assertSame([], glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite.enc') ?: []);
        $this->assertSame('SQLite format 3', file_get_contents($files[0], false, null, 0, 15));
        $this->assertFileExists($files[0].'.sha256');

        $pdo = new PDO('sqlite:'.$files[0]);
        $this->assertSame('Ada', $pdo->query('SELECT name FROM sample WHERE id = 1')->fetchColumn());

        $this->artisan('backup:verify', ['file' => $files[0], '--checksum' => true])
            ->expectsOutputToContain('Checksum OK')
            ->expectsOutputToContain('Database backup OK')
            ->assertSuccessful();

        $disabledDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups-disabled';
        config(['backup.encrypt' => false]);

        $this->artisan('db:backup', [
            '--connection' => 'backup_sqlite',
            '--path' => $disabledDirectory,
            '--keep' => 5,
        ])
            ->expectsOutputToContain('unencrypted')
            ->assertSuccessful();

        $disabledFiles = glob($disabledDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite') ?: [];
        $this->assertCount(1, $disabledFiles);
        $this->assertSame([], glob($disabledDirectory.DIRECTORY_SEPARATOR.'iems-*.enc') ?: []);
    }

    public function test_encrypted_database_backup_requires_a_key_and_cleans_partial_files(): void
    {
        $source = $this->tempDirectory.DIRECTORY_SEPARATOR.'source.sqlite';
        $this->makeSqliteConnection($source);

        config([
            'backup.encrypt' => true,
            'backup.files.key' => '',
            'app.key' => '',
        ]);

        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';

        $this->artisan('db:backup', [
            '--connection' => 'backup_sqlite',
            '--path' => $backupDirectory,
            '--keep' => 2,
        ])
            ->expectsOutputToContain('No backup encryption key is configured.')
            ->assertFailed();

        $this->assertSame([], glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*') ?: []);
        $this->assertSame([], glob($backupDirectory.DIRECTORY_SEPARATOR.'.iems-db-*') ?: []);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'system.backup_created']);
    }

    public function test_retention_prunes_the_oldest_database_backups_and_their_checksums(): void
    {
        $source = $this->tempDirectory.DIRECTORY_SEPARATOR.'source.sqlite';
        $this->makeSqliteConnection($source);

        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';
        File::ensureDirectoryExists($backupDirectory);

        $oldest = $backupDirectory.DIRECTORY_SEPARATOR.'iems-20260101_000000.sqlite.enc';
        $middle = $backupDirectory.DIRECTORY_SEPARATOR.'iems-20260102_000000.sqlite';
        $newest = $backupDirectory.DIRECTORY_SEPARATOR.'iems-20260103_000000.sql';

        foreach ([$oldest => 300, $middle => 200, $newest => 100] as $path => $age) {
            File::put($path, 'old-backup');
            File::put($path.'.sha256', str_repeat('a', 64).'  '.basename($path).PHP_EOL);
            touch($path, time() - $age);
        }

        $this->artisan('db:backup', [
            '--connection' => 'backup_sqlite',
            '--path' => $backupDirectory,
            '--keep' => 2,
        ])
            ->expectsOutputToContain('Pruned 2 old backup(s)')
            ->assertSuccessful();

        $this->assertFileDoesNotExist($oldest);
        $this->assertFileDoesNotExist($oldest.'.sha256');
        $this->assertFileDoesNotExist($middle);
        $this->assertFileDoesNotExist($middle.'.sha256');
        $this->assertFileExists($newest);
        $this->assertFileExists($newest.'.sha256');

        $generated = glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite.enc') ?: [];
        $this->assertCount(1, $generated);
        $this->assertFileExists($generated[0].'.sha256');

        $remaining = collect(File::files($backupDirectory))
            ->map(fn ($file) => $file->getFilename())
            ->filter(fn ($name) => preg_match('/^iems-.*\.(sql|sqlite)(\.enc)?$/', $name) === 1)
            ->values();

        $this->assertCount(2, $remaining);
    }

    public function test_database_backup_verification_rejects_tampering_wrong_keys_and_malformed_files(): void
    {
        $source = $this->tempDirectory.DIRECTORY_SEPARATOR.'source.sqlite';
        $this->makeSqliteConnection($source);

        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';

        $this->artisan('db:backup', [
            '--connection' => 'backup_sqlite',
            '--path' => $backupDirectory,
            '--keep' => 5,
        ])->assertSuccessful();

        $backup = (glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite.enc') ?: [])[0];
        $copy = $backupDirectory.DIRECTORY_SEPARATOR.'iems-20261219_120000.sqlite.enc';
        File::copy($backup, $copy);
        File::copy($backup.'.sha256', $copy.'.sha256');

        $output = $backupDirectory.DIRECTORY_SEPARATOR.'should-not-exist.sqlite';
        config(['backup.files.key' => 'wrong-key']);

        $this->artisan('backup:verify', ['file' => $copy, '--checksum' => true])
            ->expectsOutputToContain('Checksum OK')
            ->expectsOutputToContain('Database backup verification failed')
            ->expectsOutputToContain('Unable to decrypt')
            ->assertFailed();

        $this->artisan('backup:decrypt', ['file' => $copy, '--output' => $output])
            ->expectsOutputToContain('Decryption failed')
            ->assertFailed();

        $this->assertFileDoesNotExist($output);

        config(['backup.files.key' => 'test-backup-secret']);

        $this->artisan('backup:decrypt', ['file' => $copy])
            ->expectsOutputToContain('Provide --output=FILE')
            ->assertFailed();

        $plain = $backupDirectory.DIRECTORY_SEPARATOR.'not-encrypted.bin';
        File::put($plain, 'plain content');

        $this->artisan('backup:decrypt', ['file' => $plain, '--output' => $output])
            ->expectsOutputToContain('not a recognized encrypted IEMS backup')
            ->assertFailed();

        file_put_contents($backup, 'X', FILE_APPEND);

        $this->artisan('backup:verify', ['file' => $backup, '--checksum' => true])
            ->expectsOutputToContain('Checksum mismatch')
            ->assertFailed();

        $this->artisan('backup:decrypt', ['file' => $backup, '--output' => $output])
            ->expectsOutputToContain('Checksum mismatch')
            ->assertFailed();

        $this->assertFileDoesNotExist($output);

        $malformed = $backupDirectory.DIRECTORY_SEPARATOR.'iems-20261219_120001.sqlite.enc';
        File::put($malformed, BackupFileService::MAGIC.str_repeat("\0", 16).'short');
        $hash = hash_file('sha256', $malformed);
        File::put($malformed.'.sha256', $hash.'  '.basename($malformed).PHP_EOL);

        $this->artisan('backup:verify', ['file' => $malformed, '--checksum' => true])
            ->expectsOutputToContain('Checksum OK')
            ->expectsOutputToContain('truncated or malformed')
            ->assertFailed();
    }

    public function test_backup_encryption_streams_large_files_and_reads_existing_iemsenc1_archives(): void
    {
        $service = app(BackupFileService::class);
        $source = $this->tempDirectory.DIRECTORY_SEPARATOR.'large.bin';
        $payload = random_bytes(2 * 1024 * 1024 + 12345);
        File::put($source, $payload);

        $encrypted = $this->tempDirectory.DIRECTORY_SEPARATOR.'large.bin.enc';
        $service->encryptFile($source, $encrypted);

        $this->assertSame(BackupFileService::MAGIC_V2, file_get_contents($encrypted, false, null, 0, 8));
        $this->assertGreaterThan(strlen($payload), File::size($encrypted));

        $temp = $service->decryptToTemp($encrypted);

        try {
            $this->assertSame(hash('sha256', $payload), hash_file('sha256', $temp));
        } finally {
            @unlink($temp);
        }

        $key = hash('sha256', 'test-backup-secret', true);

        // Archives produced by the previous one-shot IEMSENC1 encryption path remain readable.
        $iv = random_bytes(16);
        $cipher = openssl_encrypt('legacy backup contents', 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        $legacy = $this->tempDirectory.DIRECTORY_SEPARATOR.'legacy.enc';
        File::put($legacy, BackupFileService::MAGIC.$iv.$cipher);

        $legacyTemp = $service->decryptToTemp($legacy);

        try {
            $this->assertSame('legacy backup contents', file_get_contents($legacyTemp));
        } finally {
            @unlink($legacyTemp);
        }
    }

    public function test_authenticated_encryption_rejects_tampering_truncation_trailing_data_and_handles_empty_files(): void
    {
        $service = app(BackupFileService::class);
        $source = $this->tempDirectory.DIRECTORY_SEPARATOR.'payload.txt';
        File::put($source, 'authenticated backup payload');

        $encrypted = $this->tempDirectory.DIRECTORY_SEPARATOR.'payload.txt.enc';
        $service->encryptFile($source, $encrypted);

        $raw = (string) file_get_contents($encrypted);
        $this->assertSame(BackupFileService::MAGIC_V2, substr($raw, 0, 8));
        $this->assertGreaterThan(strlen('authenticated backup payload') + 20, strlen($raw));

        $output = $this->tempDirectory.DIRECTORY_SEPARATOR.'out.txt';

        // Flip one ciphertext byte: GCM tag verification must fail and no output remains.
        $tampered = $raw;
        $offset = 20 + 5 + 2;
        $tampered[$offset] = chr(ord($tampered[$offset]) ^ 1);
        $tamperedPath = $this->tempDirectory.DIRECTORY_SEPARATOR.'tampered.enc';
        File::put($tamperedPath, $tampered);

        try {
            $service->decryptToFile($tamperedPath, $output);
            $this->fail('Tampered ciphertext should not decrypt.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Unable to decrypt', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($output);

        // Tampering with the authenticated header/base nonce must also fail.
        $badHeader = $raw;
        $badHeader[10] = chr(ord($badHeader[10]) ^ 1);
        $badHeaderPath = $this->tempDirectory.DIRECTORY_SEPARATOR.'bad-header.enc';
        File::put($badHeaderPath, $badHeader);

        try {
            $service->decryptToFile($badHeaderPath, $output);
            $this->fail('Tampered nonce should not decrypt.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Unable to decrypt', $exception->getMessage());
        }

        // Truncation and appended trailing bytes are rejected.
        $truncatedPath = $this->tempDirectory.DIRECTORY_SEPARATOR.'truncated.enc';
        File::put($truncatedPath, substr($raw, 0, -1));

        try {
            $service->decryptToFile($truncatedPath, $output);
            $this->fail('Truncated archive should not decrypt.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('truncated or malformed', $exception->getMessage());
        }

        $trailingPath = $this->tempDirectory.DIRECTORY_SEPARATOR.'trailing.enc';
        File::put($trailingPath, $raw.'X');

        try {
            $service->decryptToFile($trailingPath, $output);
            $this->fail('Trailing data should not decrypt.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('truncated or malformed', $exception->getMessage());
        }

        // Wrong key fails authentication.
        config(['backup.files.key' => 'wrong-key']);

        try {
            $service->decryptToFile($encrypted, $output);
            $this->fail('Wrong key should not decrypt.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Unable to decrypt', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($output);
        config(['backup.files.key' => 'test-backup-secret']);

        // Empty files round-trip as a single authenticated empty final frame.
        $empty = $this->tempDirectory.DIRECTORY_SEPARATOR.'empty.bin';
        File::put($empty, '');
        $emptyEncrypted = $this->tempDirectory.DIRECTORY_SEPARATOR.'empty.bin.enc';
        $service->encryptFile($empty, $emptyEncrypted);
        $this->assertSame(BackupFileService::MAGIC_V2, file_get_contents($emptyEncrypted, false, null, 0, 8));

        $emptyTemp = $service->decryptToTemp($emptyEncrypted);

        try {
            $this->assertSame('', file_get_contents($emptyTemp));
        } finally {
            @unlink($emptyTemp);
        }
    }

    public function test_database_backup_uploads_encrypted_dump_and_checksum_sidecar_offsite(): void
    {
        $source = $this->tempDirectory.DIRECTORY_SEPARATOR.'source.sqlite';
        $this->makeSqliteConnection($source);

        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';

        config([
            'backup.offsite.disk' => 'offsite',
            'backup.offsite.database_path' => 'backups/database',
        ]);
        Storage::fake('offsite');

        $this->artisan('db:backup', [
            '--connection' => 'backup_sqlite',
            '--path' => $backupDirectory,
            '--keep' => 2,
        ])
            ->expectsOutputToContain('Backup created:')
            ->expectsOutputToContain('Uploaded to disk offsite: backups/database/')
            ->assertSuccessful();

        $files = glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite.enc') ?: [];
        $this->assertCount(1, $files);
        $backup = $files[0];
        $remote = 'backups/database/'.basename($backup);

        Storage::disk('offsite')->assertExists($remote);
        Storage::disk('offsite')->assertExists($remote.'.sha256');
        $this->assertSame(hash_file('sha256', $backup), hash('sha256', (string) Storage::disk('offsite')->get($remote)));
        $this->assertSame((string) file_get_contents($backup.'.sha256'), Storage::disk('offsite')->get($remote.'.sha256'));

        $created = AuditLog::query()->where('action', 'system.backup_created')->latest('id')->first();
        $this->assertNotNull($created);

        $uploaded = AuditLog::query()->where('action', 'system.backup_uploaded')->latest('id')->first();
        $this->assertNotNull($uploaded);
        $this->assertSame(basename($backup), $uploaded->new_values['file']);
        $this->assertSame('offsite', $uploaded->new_values['disk']);
        $this->assertSame($remote, $uploaded->new_values['remote']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'system.backup_offsite_failed']);
    }

    public function test_database_backup_no_offsite_option_skips_the_remote_copy(): void
    {
        $source = $this->tempDirectory.DIRECTORY_SEPARATOR.'source.sqlite';
        $this->makeSqliteConnection($source);

        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';

        config([
            'backup.offsite.disk' => 'offsite',
            'backup.offsite.database_path' => 'backups/database',
        ]);
        Storage::fake('offsite');

        $this->artisan('db:backup', [
            '--connection' => 'backup_sqlite',
            '--path' => $backupDirectory,
            '--keep' => 2,
            '--no-offsite' => true,
        ])
            ->expectsOutputToContain('Backup created:')
            ->assertSuccessful();

        $files = glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite.enc') ?: [];
        $this->assertCount(1, $files);
        $this->assertFileExists($files[0].'.sha256');
        $this->assertSame([], Storage::disk('offsite')->allFiles());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'system.backup_uploaded']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'system.backup_offsite_failed']);
    }

    public function test_database_backup_offsite_failure_keeps_the_local_backup_and_is_audited(): void
    {
        $source = $this->tempDirectory.DIRECTORY_SEPARATOR.'source.sqlite';
        $this->makeSqliteConnection($source);

        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';

        config([
            'backup.offsite.disk' => 'missing-offsite-disk',
            'backup.offsite.database_path' => 'backups/database',
        ]);

        $this->artisan('db:backup', [
            '--connection' => 'backup_sqlite',
            '--path' => $backupDirectory,
            '--keep' => 2,
        ])
            ->expectsOutputToContain('Backup created:')
            ->expectsOutputToContain('Off-site upload failed:')
            ->assertFailed();

        $files = glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite.enc') ?: [];
        $this->assertCount(1, $files);
        $this->assertFileExists($files[0].'.sha256');

        $this->assertDatabaseHas('audit_logs', ['action' => 'system.backup_created']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'system.backup_uploaded']);

        $failed = AuditLog::query()->where('action', 'system.backup_offsite_failed')->latest('id')->first();
        $this->assertNotNull($failed);
        $this->assertSame(basename($files[0]), $failed->new_values['file']);
        $this->assertNotEmpty($failed->new_values['error']);
    }

    public function test_in_memory_sqlite_database_cannot_be_backed_up(): void
    {
        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';
        $defaultConnection = config('database.default');

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);

        try {
            $this->artisan('db:backup', [
                '--path' => $backupDirectory,
            ])
                ->expectsOutputToContain('In-memory SQLite databases cannot be backed up to disk.')
                ->assertFailed();
        } finally {
            config(['database.default' => $defaultConnection]);
        }

        $this->assertSame([], glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*') ?: []);
    }

    public function test_keep_option_must_be_positive(): void
    {
        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';

        $this->artisan('db:backup', [
            '--path' => $backupDirectory,
            '--keep' => 0,
        ])
            ->expectsOutputToContain('The --keep option must be at least 1.')
            ->assertFailed();
    }
}
