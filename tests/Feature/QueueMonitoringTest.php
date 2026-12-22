<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\School;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class QueueMonitoringTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function payload(string $displayName, string $command = '{"job":"demo"}', int $attempts = 2, ?int $retryUntil = null): string
    {
        $payload = [
            'uuid' => (string) Str::uuid(),
            'displayName' => $displayName,
            'job' => 'Illuminate\Queue\CallQueuedHandler@call',
            'maxTries' => 3,
            'maxExceptions' => null,
            'failOnTimeout' => false,
            'backoff' => null,
            'timeout' => 60,
            'data' => [
                'commandName' => $displayName,
                'command' => $command,
            ],
            'attempts' => $attempts,
        ];

        if ($retryUntil !== null) {
            $payload['retryUntil'] = $retryUntil;
        }

        return (string) json_encode($payload, JSON_THROW_ON_ERROR);
    }

    private function insertFailedJob(
        string $uuid,
        string $payload,
        string $connection = 'database',
        string $queue = 'default',
        string $exception = "RuntimeException: SMS gateway timeout\n#0 internal trace",
    ): void {
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => $connection,
            'queue' => $queue,
            'payload' => $payload,
            'exception' => $exception,
            'failed_at' => now()->subMinutes(5)->toDateTimeString(),
        ]);
    }

    private function insertJob(string $queue, int $availableAt, int $createdAt, ?int $reservedAt = null): void
    {
        DB::table('jobs')->insert([
            'queue' => $queue,
            'payload' => '{"job":"demo"}',
            'attempts' => $reservedAt === null ? 0 : 1,
            'reserved_at' => $reservedAt,
            'available_at' => $availableAt,
            'created_at' => $createdAt,
        ]);
    }

    public function test_queue_health_screen_requires_permission_and_reports_database_queue_counts(): void
    {
        $this->seedAccessControl();

        config([
            'queue.default' => 'database',
            'queue.failed.driver' => 'database-uuids',
        ]);

        $school = School::factory()->create();
        $schoolAdmin = $this->userWithRole($school, 'school_admin');
        $teacher = $this->userWithRole($school, 'teacher');
        $platformAdmin = $this->platformAdmin();
        $dummyUuid = (string) Str::uuid();

        foreach ([$schoolAdmin, $teacher] as $user) {
            $this->actingAs($user)->get(route('platform.queue.index'))->assertForbidden();
            $this->actingAs($user)->post(route('platform.queue.retry', $dummyUuid))->assertForbidden();
            $this->actingAs($user)->post(route('platform.queue.forget', $dummyUuid))->assertForbidden();
        }

        $now = now()->getTimestamp();
        $this->insertJob('default', $now - 60, $now - 120);
        $this->insertJob('default', $now + 600, $now - 30);
        $this->insertJob('default', $now - 60, $now - 10, $now - 5);

        $failedUuid = (string) Str::uuid();
        $this->insertFailedJob(
            $failedUuid,
            $this->payload('App\Jobs\SendSmsJob', 'SECRET-COMMAND-PAYLOAD marker', 3),
            exception: "RuntimeException: SMS gateway timeout\n#0 SECRET-TRACE-LINE",
        );

        $response = $this->actingAs($platformAdmin)
            ->get(route('platform.queue.index'))
            ->assertOk()
            ->assertSee('Queue health')
            ->assertSee('Ready pending jobs')
            ->assertSee('Oldest reservation')
            ->assertSee('queue:health')
            ->assertSee('SendSmsJob')
            ->assertSee($failedUuid)
            ->assertSee('RuntimeException: SMS gateway timeout')
            ->assertSee(route('platform.queue.retry', $failedUuid), false)
            ->assertSee(route('platform.queue.forget', $failedUuid), false)
            ->assertSee(route('platform.queue.index'), false)
            ->assertDontSee('SECRET-COMMAND-PAYLOAD')
            ->assertDontSee('SECRET-TRACE-LINE');

        $response->assertViewHas('summary', function (array $summary): bool {
            return $summary['connection'] === 'database'
                && $summary['driver'] === 'database'
                && $summary['queue'] === 'default'
                && $summary['database_queue'] === true
                && $summary['pending'] === 1
                && $summary['reserved'] === 1
                && $summary['delayed'] === 1
                && $summary['oldest_pending_at'] !== null
                && $summary['oldest_reserved_at'] !== null
                && $summary['failed'] === 1
                && $summary['latest_failed_at'] !== null
                && $summary['failed_monitorable'] === true;
        });

        $response->assertViewHas('failedJobs', function ($jobs) use ($failedUuid): bool {
            return $jobs->count() === 1
                && $jobs[0]['uuid'] === $failedUuid
                && $jobs[0]['name'] === 'App\Jobs\SendSmsJob'
                && $jobs[0]['short_name'] === 'SendSmsJob'
                && $jobs[0]['queue'] === 'default'
                && $jobs[0]['connection'] === 'database'
                && $jobs[0]['exception'] === 'RuntimeException: SMS gateway timeout';
        });
    }

    public function test_queue_health_reports_non_database_and_unsupported_failed_driver_honestly(): void
    {
        $this->seedAccessControl();

        config([
            'queue.default' => 'sync',
            'queue.failed.driver' => 'null',
        ]);

        $platformAdmin = $this->platformAdmin();
        $uuid = (string) Str::uuid();
        $this->insertFailedJob($uuid, $this->payload('App\Jobs\SendSmsJob'));

        $response = $this->actingAs($platformAdmin)
            ->get(route('platform.queue.index'))
            ->assertOk()
            ->assertSee('uses the <strong>sync</strong> driver, not the database queue', false)
            ->assertSee('QUEUE_CONNECTION=database')
            ->assertSee('Failed jobs cannot be listed or managed from this screen.')
            ->assertSee('No failed jobs are recorded in the failed-job table.')
            ->assertDontSee('SendSmsJob');

        $response->assertViewHas('summary', function (array $summary): bool {
            return $summary['connection'] === 'sync'
                && $summary['driver'] === 'sync'
                && $summary['database_queue'] === false
                && $summary['pending'] === null
                && $summary['reserved'] === null
                && $summary['delayed'] === null
                && $summary['oldest_pending_at'] === null
                && $summary['failed'] === null
                && $summary['latest_failed_at'] === null
                && $summary['failed_driver'] === 'null'
                && $summary['failed_monitorable'] === false;
        });

        $this->actingAs($platformAdmin)
            ->post(route('platform.queue.retry', $uuid))
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'database-uuids'));

        $this->actingAs($platformAdmin)
            ->post(route('platform.queue.forget', $uuid))
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'database-uuids'));

        $this->assertDatabaseHas('failed_jobs', ['uuid' => $uuid]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'system.queue_job_retried']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'system.queue_job_forgotten']);
    }

    public function test_retrying_failed_job_requeues_payload_resets_attempts_and_audits(): void
    {
        $this->seedAccessControl();

        config([
            'queue.default' => 'database',
            'queue.failed.driver' => 'database-uuids',
        ]);

        $platformAdmin = $this->platformAdmin();
        $uuid = (string) Str::uuid();
        $this->insertFailedJob($uuid, $this->payload('App\Jobs\SendSmsJob', 'SECRET-RETRY-PAYLOAD', 4));

        $this->actingAs($platformAdmin)
            ->from(route('platform.queue.index'))
            ->post(route('platform.queue.retry', $uuid))
            ->assertRedirect(route('platform.queue.index'))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'pushed back onto the database queue') && str_contains($message, 'only when a queue worker is running'));

        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuid]);
        $this->assertSame(1, DB::table('jobs')->count());

        $job = DB::table('jobs')->first();
        $this->assertNotNull($job);
        $this->assertSame('default', $job->queue);
        $this->assertSame(0, (int) $job->attempts);
        $this->assertNull($job->reserved_at);
        $this->assertLessThanOrEqual(now()->getTimestamp(), (int) $job->available_at);

        $decoded = json_decode((string) $job->payload, true);
        $this->assertSame(0, $decoded['attempts']);
        $this->assertSame('App\Jobs\SendSmsJob', $decoded['displayName']);
        $this->assertSame('SECRET-RETRY-PAYLOAD', $decoded['data']['command']);

        $audit = AuditLog::query()->where('action', 'system.queue_job_retried')->sole();
        $this->assertSame($uuid, $audit->new_values['uuid']);
        $this->assertSame('database', $audit->new_values['connection']);
        $this->assertSame('default', $audit->new_values['queue']);
        $this->assertSame('App\Jobs\SendSmsJob', $audit->new_values['job']);
        $this->assertStringNotContainsString('SECRET-RETRY-PAYLOAD', (string) json_encode($audit->new_values));
        $this->assertStringNotContainsString('SECRET-RETRY-PAYLOAD', (string) $audit->description);

        // A missing UUID is a 404 and writes no audit row.
        $this->actingAs($platformAdmin)
            ->post(route('platform.queue.retry', (string) Str::uuid()))
            ->assertNotFound();

        // Invalid payloads are rejected without pushing or deleting the failed record.
        $invalidUuid = (string) Str::uuid();
        $this->insertFailedJob($invalidUuid, 'not-json');

        $this->actingAs($platformAdmin)
            ->post(route('platform.queue.retry', $invalidUuid))
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'not valid JSON'));

        $this->assertDatabaseHas('failed_jobs', ['uuid' => $invalidUuid]);
        $this->assertSame(1, DB::table('jobs')->count());

        // Unknown queue connections and sync connections are refused safely.
        $unknownConnectionUuid = (string) Str::uuid();
        $this->insertFailedJob($unknownConnectionUuid, $this->payload('App\Jobs\SendSmsJob'), connection: 'ghost');

        $this->actingAs($platformAdmin)
            ->post(route('platform.queue.retry', $unknownConnectionUuid))
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'not configured'));

        $syncConnectionUuid = (string) Str::uuid();
        $this->insertFailedJob($syncConnectionUuid, $this->payload('App\Jobs\SendSmsJob'), connection: 'sync');

        $this->actingAs($platformAdmin)
            ->post(route('platform.queue.retry', $syncConnectionUuid))
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'sync queue'));

        $this->assertDatabaseHas('failed_jobs', ['uuid' => $unknownConnectionUuid]);
        $this->assertDatabaseHas('failed_jobs', ['uuid' => $syncConnectionUuid]);
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'system.queue_job_retried')->count());
    }

    public function test_forgetting_failed_job_deletes_only_failure_record_and_audits(): void
    {
        $this->seedAccessControl();

        config([
            'queue.default' => 'database',
            'queue.failed.driver' => 'database-uuids',
        ]);

        $platformAdmin = $this->platformAdmin();
        $uuid = (string) Str::uuid();
        $malformedUuid = (string) Str::uuid();

        $this->insertFailedJob($uuid, $this->payload('App\Jobs\SendEmailJob', 'SECRET-FORGET-PAYLOAD'));
        $this->insertFailedJob(
            $malformedUuid,
            'not-json',
            exception: 'RuntimeException: '.str_repeat('x', 240)."\nSECOND-LINE-SECRET",
        );

        $page = $this->actingAs($platformAdmin)
            ->get(route('platform.queue.index'))
            ->assertOk()
            ->assertSee('SendEmailJob')
            ->assertSee('Unknown job')
            ->assertDontSee('SECRET-FORGET-PAYLOAD')
            ->assertDontSee('SECOND-LINE-SECRET')
            ->assertSee('...');

        $page->assertViewHas('failedJobs', fn ($jobs) => $jobs->count() === 2);

        $this->actingAs($platformAdmin)
            ->from(route('platform.queue.index'))
            ->post(route('platform.queue.forget', $uuid))
            ->assertRedirect(route('platform.queue.index'))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'removed from the failed log') && str_contains($message, 'was not completed'));

        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuid]);
        $this->assertSame(0, DB::table('jobs')->count());

        $audit = AuditLog::query()->where('action', 'system.queue_job_forgotten')->sole();
        $this->assertSame($uuid, $audit->new_values['uuid']);
        $this->assertSame('default', $audit->new_values['queue']);
        $this->assertSame('database', $audit->new_values['connection']);
        $this->assertSame('App\Jobs\SendEmailJob', $audit->new_values['job']);
        $this->assertStringNotContainsString('SECRET-FORGET-PAYLOAD', (string) json_encode($audit->new_values));

        $this->actingAs($platformAdmin)
            ->post(route('platform.queue.forget', $uuid))
            ->assertNotFound();

        $this->actingAs($platformAdmin)
            ->post(route('platform.queue.forget', $malformedUuid))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'system.queue_job_forgotten')->count());
    }

    public function test_retrying_failed_job_drops_expired_retry_until_deadline(): void
    {
        $this->seedAccessControl();

        config([
            'queue.default' => 'database',
            'queue.failed.driver' => 'database-uuids',
        ]);

        $platformAdmin = $this->platformAdmin();
        $uuid = (string) Str::uuid();
        $this->insertFailedJob(
            $uuid,
            $this->payload('App\Jobs\SendSmsJob', 'SECRET-EXPIRED-PAYLOAD', 3, now()->subHour()->getTimestamp()),
        );

        $this->actingAs($platformAdmin)
            ->from(route('platform.queue.index'))
            ->post(route('platform.queue.retry', $uuid))
            ->assertRedirect(route('platform.queue.index'))
            ->assertSessionHas('success');

        $decoded = json_decode((string) DB::table('jobs')->value('payload'), true);

        $this->assertIsArray($decoded);
        $this->assertArrayNotHasKey('retryUntil', $decoded);
        $this->assertSame(0, $decoded['attempts']);
        $this->assertSame('App\Jobs\SendSmsJob', $decoded['displayName']);
        $this->assertSame('SECRET-EXPIRED-PAYLOAD', $decoded['data']['command']);
        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuid]);
    }

    public function test_queue_health_command_reports_healthy_database_queue_and_is_scheduled(): void
    {
        config([
            'queue.default' => 'database',
            'queue.failed.driver' => 'database-uuids',
        ]);

        $exitCode = Artisan::call('queue:health', ['--json' => true]);
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $exitCode);
        $this->assertTrue($report['healthy']);
        $this->assertSame([], $report['warnings']);
        $this->assertSame('database', $report['summary']['connection']);
        $this->assertSame('database', $report['summary']['driver']);
        $this->assertSame('default', $report['summary']['queue']);
        $this->assertTrue($report['summary']['database_queue']);
        $this->assertSame(0, $report['summary']['pending']);
        $this->assertSame(0, $report['summary']['reserved']);
        $this->assertSame(0, $report['summary']['delayed']);
        $this->assertNull($report['summary']['oldest_pending_at']);
        $this->assertNull($report['summary']['oldest_reserved_at']);
        $this->assertSame(0, $report['summary']['failed']);
        $this->assertNull($report['summary']['latest_failed_at']);

        $events = collect(app(Schedule::class)->events());
        $this->assertTrue($events->contains(
            fn ($event) => str_contains((string) $event->command, 'queue:health')
                && $event->expression === '*/15 * * * *'
        ));
    }

    public function test_queue_health_command_warns_about_stale_pending_and_stuck_reserved_jobs(): void
    {
        config([
            'queue.default' => 'database',
            'queue.failed.driver' => 'database-uuids',
        ]);

        $now = now()->getTimestamp();
        $this->insertJob('default', $now - 3600, $now - 3600);
        $this->insertJob('default', $now - 60, $now - 600, $now - 600);

        $exitCode = Artisan::call('queue:health', [
            '--json' => true,
            '--pending-minutes' => 15,
        ]);
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $exitCode);
        $this->assertFalse($report['healthy']);
        $this->assertSame(1, $report['summary']['pending']);
        $this->assertSame(1, $report['summary']['reserved']);
        $this->assertSame(
            ['pending_jobs_stale', 'reserved_jobs_stuck'],
            array_column($report['warnings'], 'code'),
        );

        $this->artisan('queue:health', [
            '--pending-minutes' => 15,
            '--fail-on-warning' => true,
        ])
            ->expectsOutputToContain('pending_jobs_stale')
            ->expectsOutputToContain('reserved_jobs_stuck')
            ->expectsOutputToContain('No queue state was changed.')
            ->assertFailed();
    }

    public function test_queue_health_command_warns_about_failed_jobs_and_unmonitorable_drivers(): void
    {
        config([
            'queue.default' => 'database',
            'queue.failed.driver' => 'database-uuids',
        ]);

        $this->insertFailedJob((string) Str::uuid(), $this->payload('App\Jobs\SendSmsJob'));

        $exitCode = Artisan::call('queue:health', ['--json' => true]);
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $exitCode);
        $this->assertFalse($report['healthy']);
        $this->assertSame(1, $report['summary']['failed']);
        $this->assertSame(['failed_jobs_present'], array_column($report['warnings'], 'code'));

        config([
            'queue.default' => 'sync',
            'queue.failed.driver' => 'null',
        ]);

        $exitCode = Artisan::call('queue:health', ['--json' => true]);
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $exitCode);
        $this->assertFalse($report['healthy']);
        $this->assertFalse($report['summary']['database_queue']);
        $this->assertNull($report['summary']['pending']);
        $this->assertNull($report['summary']['oldest_reserved_at']);
        $this->assertNull($report['summary']['failed']);
        $this->assertSame(
            ['queue_not_monitorable', 'failed_jobs_not_monitorable'],
            array_column($report['warnings'], 'code'),
        );
    }

    public function test_queue_health_command_rejects_invalid_thresholds(): void
    {
        $this->artisan('queue:health', ['--pending-minutes' => -1])
            ->expectsOutputToContain('zero or greater')
            ->assertFailed();

        $this->artisan('queue:health', ['--failed-threshold' => -1])
            ->expectsOutputToContain('zero or greater')
            ->assertFailed();
    }
}
