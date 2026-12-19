<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\School;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class FilesBackupTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected string $tempDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'iems-files-backup-test-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->tempDirectory);
    }

    protected function tearDown(): void
    {
        if (isset($this->tempDirectory) && File::isDirectory($this->tempDirectory)) {
            File::deleteDirectory($this->tempDirectory);
        }

        parent::tearDown();
    }

    /**
     * @return array{private: string, public: string, env: string}
     */
    protected function makeSourceFiles(): array
    {
        $private = $this->tempDirectory.DIRECTORY_SEPARATOR.'private';
        $public = $this->tempDirectory.DIRECTORY_SEPARATOR.'public';
        $env = $this->tempDirectory.DIRECTORY_SEPARATOR.'.env';

        File::ensureDirectoryExists($private.DIRECTORY_SEPARATOR.'sub');
        File::ensureDirectoryExists($public);

        File::put($private.DIRECTORY_SEPARATOR.'notes.txt', 'private note');
        File::put($private.DIRECTORY_SEPARATOR.'sub'.DIRECTORY_SEPARATOR.'deep.txt', 'nested file');
        File::put($public.DIRECTORY_SEPARATOR.'logo.txt', 'public logo');
        File::put($env, "APP_NAME=IEMS\nAPP_ENV=testing\n");

        return ['private' => $private, 'public' => $public, 'env' => $env];
    }

    public function test_files_backup_creates_encrypted_archive_with_checksum_prunes_and_uploads_offsite(): void
    {
        $sources = $this->makeSourceFiles();
        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';

        File::ensureDirectoryExists($backupDirectory);

        $oldest = $backupDirectory.DIRECTORY_SEPARATOR.'iems-files-20260101_000000.zip';
        $middle = $backupDirectory.DIRECTORY_SEPARATOR.'iems-files-20260102_000000.zip.enc';

        foreach ([$oldest => 300, $middle => 200] as $path => $age) {
            File::put($path, 'old-archive');
            File::put($path.'.sha256', str_repeat('a', 64).'  '.basename($path).PHP_EOL);
            touch($path, time() - $age);
        }

        config([
            'backup.files.include' => [$sources['private'], $sources['public'], $sources['env']],
            'backup.files.encrypt' => true,
            'backup.files.key' => 'test-backup-secret',
            'backup.offsite.disk' => 'offsite',
            'backup.offsite.path' => 'backups/files',
        ]);

        Storage::fake('offsite');

        $this->artisan('backup:files', [
            '--path' => $backupDirectory,
            '--keep' => 2,
        ])
            ->expectsOutputToContain('Files backup created:')
            ->expectsOutputToContain('4 files')
            ->expectsOutputToContain('encrypted')
            ->expectsOutputToContain('Pruned 1 old file archive(s)')
            ->expectsOutputToContain('Uploaded to disk offsite')
            ->assertSuccessful();

        $this->assertFileDoesNotExist($oldest);
        $this->assertFileDoesNotExist($oldest.'.sha256');
        $this->assertFileExists($middle);

        $archives = collect(glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-files-*.zip.enc') ?: [])
            ->reject(fn ($path) => $path === $middle)
            ->values();

        $this->assertCount(1, $archives);
        $archive = $archives->first();

        $this->assertStringStartsWith('IEMSENC2', (string) file_get_contents($archive, false, null, 0, 8));
        $this->assertFileExists($archive.'.sha256');
        $expectedHash = hash_file('sha256', $archive);
        $this->assertStringStartsWith($expectedHash, (string) file_get_contents($archive.'.sha256'));

        Storage::disk('offsite')->assertExists('backups/files/'.basename($archive));
        Storage::disk('offsite')->assertExists('backups/files/'.basename($archive).'.sha256');

        $this->assertTrue(AuditLog::query()->where('action', 'system.files_backup_created')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'system.files_backup_uploaded')->exists());

        $this->artisan('backup:verify', ['file' => $archive, '--checksum' => true])
            ->expectsOutputToContain('Checksum OK')
            ->expectsOutputToContain('Files backup OK: 4 entries')
            ->assertSuccessful();
    }

    public function test_files_backup_restore_drill_overwrite_guard_and_unsafe_archive_rejection(): void
    {
        $sources = $this->makeSourceFiles();
        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';

        config([
            'backup.files.include' => [$sources['private'], $sources['public'], $sources['env']],
            'backup.files.encrypt' => false,
            'backup.files.key' => 'test-backup-secret',
            'backup.offsite.disk' => '',
        ]);

        $this->artisan('backup:files', [
            '--path' => $backupDirectory,
            '--keep' => 5,
            '--no-offsite' => true,
        ])
            ->expectsOutputToContain('unencrypted')
            ->assertSuccessful();

        $archives = glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-files-*.zip') ?: [];
        $this->assertCount(1, $archives);
        $archive = $archives[0];

        $this->artisan('backup:verify', ['file' => $archive, '--checksum' => true])
            ->expectsOutputToContain('Checksum OK')
            ->assertSuccessful();

        $target = $this->tempDirectory.DIRECTORY_SEPARATOR.'restored';

        $this->artisan('backup:restore-files', [
            'archive' => $archive,
            '--target' => $target,
        ])
            ->expectsOutputToContain('Restored 4 file(s)')
            ->assertSuccessful();

        $this->assertSame('private note', file_get_contents($target.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'notes.txt'));
        $this->assertSame('nested file', file_get_contents($target.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'sub'.DIRECTORY_SEPARATOR.'deep.txt'));
        $this->assertSame('public logo', file_get_contents($target.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'logo.txt'));
        $this->assertStringContainsString('APP_NAME=IEMS', (string) file_get_contents($target.DIRECTORY_SEPARATOR.'.env'));

        // Existing files are protected unless --force is supplied.
        File::put($target.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'notes.txt', 'locally modified');

        $this->artisan('backup:restore-files', [
            'archive' => $archive,
            '--target' => $target,
        ])
            ->expectsOutputToContain('Target file already exists')
            ->assertFailed();

        $this->assertSame('locally modified', file_get_contents($target.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'notes.txt'));

        $this->artisan('backup:restore-files', [
            'archive' => $archive,
            '--target' => $target,
            '--force' => true,
        ])
            ->expectsOutputToContain('Restored 4 file(s)')
            ->assertSuccessful();

        $this->assertSame('private note', file_get_contents($target.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'notes.txt'));

        // Tampered archives fail checksum verification.
        $tampered = $this->tempDirectory.DIRECTORY_SEPARATOR.'tampered.zip';
        File::copy($archive, $tampered);
        $this->artisan('backup:verify', ['file' => $tampered, '--checksum' => true])
            ->expectsOutputToContain('No valid .sha256 checksum sidecar was found')
            ->assertFailed();

        File::copy($archive.'.sha256', $tampered.'.sha256');
        file_put_contents($tampered, 'X', FILE_APPEND);

        $this->artisan('backup:verify', ['file' => $tampered, '--checksum' => true])
            ->expectsOutputToContain('Checksum mismatch')
            ->assertFailed();

        // A zip-slip entry is rejected before anything is extracted.
        $malicious = $this->tempDirectory.DIRECTORY_SEPARATOR.'iems-files-malicious.zip';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($malicious, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('../evil.txt', 'bad');
        $zip->close();

        $maliciousTarget = $this->tempDirectory.DIRECTORY_SEPARATOR.'malicious-target';
        $this->artisan('backup:restore-files', [
            'archive' => $malicious,
            '--target' => $maliciousTarget,
        ])
            ->expectsOutputToContain('Unsafe path in archive')
            ->assertFailed();

        $this->assertFileDoesNotExist($this->tempDirectory.DIRECTORY_SEPARATOR.'evil.txt');
        $this->assertFileDoesNotExist($maliciousTarget.DIRECTORY_SEPARATOR.'evil.txt');

        // A target directory is required for safety.
        $this->artisan('backup:restore-files', ['archive' => $archive])
            ->expectsOutputToContain('Provide --target=DIRECTORY')
            ->assertFailed();
    }

    public function test_backups_screen_is_platform_only_lists_checksums_and_downloads_safely(): void
    {
        $this->seedAccessControl();

        $dbDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'db-backups';
        $filesDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'file-backups';
        File::ensureDirectoryExists($dbDirectory);
        File::ensureDirectoryExists($filesDirectory);

        $dbFile = $dbDirectory.DIRECTORY_SEPARATOR.'iems-20261216_013000.sql';
        File::put($dbFile, '-- dump');

        $encryptedDbFile = $dbDirectory.DIRECTORY_SEPARATOR.'iems-20261215_013000.sql.enc';
        File::put($encryptedDbFile, 'IEMSENC1-encrypted-dump');
        $dbChecksum = hash_file('sha256', $encryptedDbFile);
        File::put($encryptedDbFile.'.sha256', $dbChecksum.'  iems-20261215_013000.sql.enc'.PHP_EOL);

        $filesArchive = $filesDirectory.DIRECTORY_SEPARATOR.'iems-files-20261216_014500.zip.enc';
        File::put($filesArchive, 'IEMSENC1-dummy');
        $checksum = hash_file('sha256', $filesArchive);
        File::put($filesArchive.'.sha256', $checksum.'  iems-files-20261216_014500.zip.enc'.PHP_EOL);

        config([
            'backup.path' => $dbDirectory,
            'backup.files.path' => $filesDirectory,
            'backup.keep' => 4,
            'backup.files.keep' => 6,
            'backup.encrypt' => true,
            'backup.files.encrypt' => true,
            'backup.files.key' => 'secret',
            'backup.offsite.disk' => 's3',
        ]);

        $superAdmin = $this->platformAdmin();
        $multiSchool = $this->userWithRole(null, 'multi_school_admin');
        $school = School::factory()->create();
        $schoolAdmin = $this->userWithRole($school, 'school_admin');

        $this->actingAs($multiSchool)->get(route('platform.backups.index'))->assertForbidden();
        $this->actingAs($schoolAdmin)->get(route('platform.backups.index'))->assertForbidden();
        $this->actingAs($schoolAdmin)->get(route('platform.backups.download', 'iems-20261216_013000.sql'))->assertForbidden();

        $this->actingAs($superAdmin)
            ->get(route('platform.backups.index'))
            ->assertOk()
            ->assertSee('iems-20261216_013000.sql')
            ->assertSee('iems-20261215_013000.sql.enc')
            ->assertSee('iems-files-20261216_014500.zip.enc')
            ->assertSee('Database encryption:')
            ->assertSee('Files encryption:')
            ->assertSee('Encrypted')
            ->assertSee('sidecar present')
            ->assertSee('backup:decrypt')
            ->assertSee('4 database, 6 files');

        $this->actingAs($superAdmin)
            ->get(route('platform.backups.download', 'iems-20261216_013000.sql'))
            ->assertOk()
            ->assertDownload('iems-20261216_013000.sql');

        $this->actingAs($superAdmin)
            ->get(route('platform.backups.download', 'iems-20261215_013000.sql.enc'))
            ->assertOk()
            ->assertDownload('iems-20261215_013000.sql.enc');

        $this->actingAs($superAdmin)
            ->get(route('platform.backups.download', 'iems-files-20261216_014500.zip.enc'))
            ->assertOk()
            ->assertDownload('iems-files-20261216_014500.zip.enc');

        $this->actingAs($superAdmin)
            ->get(route('platform.backups.download', 'iems-missing.sql'))
            ->assertNotFound();

        $this->assertTrue(AuditLog::query()->where('action', 'system.backup_downloaded')->exists());
    }
}
