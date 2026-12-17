<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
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

    public function test_sqlite_database_is_backed_up_and_backup_is_readable(): void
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
            ->assertSuccessful();

        $files = glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite') ?: [];
        $this->assertCount(1, $files);
        $this->assertGreaterThan(0, filesize($files[0]));
        $this->assertStringStartsWith('SQLite format 3', file_get_contents($files[0], false, null, 0, 15));

        $pdo = new PDO('sqlite:'.$files[0]);
        $name = $pdo->query('SELECT name FROM sample WHERE id = 1')->fetchColumn();
        $this->assertSame('Ada', $name);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'system.backup_created',
        ]);
    }

    public function test_retention_prunes_the_oldest_backup_files(): void
    {
        $source = $this->tempDirectory.DIRECTORY_SEPARATOR.'source.sqlite';
        $this->makeSqliteConnection($source);

        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';
        File::ensureDirectoryExists($backupDirectory);

        $oldest = $backupDirectory.DIRECTORY_SEPARATOR.'iems-20260101_000000.sqlite';
        $middle = $backupDirectory.DIRECTORY_SEPARATOR.'iems-20260102_000000.sqlite';
        $newest = $backupDirectory.DIRECTORY_SEPARATOR.'iems-20260103_000000.sqlite';

        foreach ([$oldest => 300, $middle => 200, $newest => 100] as $path => $age) {
            File::put($path, 'old-backup');
            touch($path, time() - $age);
        }

        $this->artisan('db:backup', [
            '--connection' => 'backup_sqlite',
            '--path' => $backupDirectory,
            '--keep' => 2,
        ])
            ->expectsOutputToContain('Pruned 2 old backup(s)')
            ->assertSuccessful();

        $files = glob($backupDirectory.DIRECTORY_SEPARATOR.'iems-*.sqlite') ?: [];
        $this->assertCount(2, $files);
        $this->assertFileDoesNotExist($oldest);
        $this->assertFileDoesNotExist($middle);
        $this->assertFileExists($newest);
    }

    public function test_in_memory_sqlite_database_cannot_be_backed_up(): void
    {
        $backupDirectory = $this->tempDirectory.DIRECTORY_SEPARATOR.'backups';

        $this->artisan('db:backup', [
            '--path' => $backupDirectory,
        ])
            ->expectsOutputToContain('In-memory SQLite databases cannot be backed up to disk.')
            ->assertFailed();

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
