<?php

namespace App\Services\Queue;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Throwable;

/**
 * Read-only summary of the configured queue plus safe failed-job operations.
 *
 * Failed job payloads are never rendered; only the job's display name and the
 * first line of the exception are shown.
 */
class QueueHealthService
{
    public const RECENT_LIMIT = 50;

    /**
     * Summarize the configured queue connection and failed-job table.
     *
     * @return array{
     *   connection: string,
     *   driver: string,
     *   queue: string,
     *   retry_after: int,
     *   database_queue: bool,
     *   pending: int|null,
     *   reserved: int|null,
     *   delayed: int|null,
     *   oldest_pending_at: CarbonImmutable|null,
     *   oldest_reserved_at: CarbonImmutable|null,
     *   failed: int|null,
     *   latest_failed_at: CarbonImmutable|null,
     *   failed_driver: string,
     *   failed_monitorable: bool
     * }
     */
    public function summary(): array
    {
        $connectionName = (string) config('queue.default', 'sync');
        $connectionConfig = (array) config("queue.connections.{$connectionName}", []);
        $driver = (string) ($connectionConfig['driver'] ?? $connectionName);
        $queueName = (string) ($connectionConfig['queue'] ?? 'default');
        $retryAfter = (int) ($connectionConfig['retry_after'] ?? 90);
        $databaseQueue = $driver === 'database';
        $now = now()->getTimestamp();

        $pending = null;
        $reserved = null;
        $delayed = null;
        $oldestPendingAt = null;
        $oldestReservedAt = null;

        if ($databaseQueue) {
            $query = $this->jobsTableQuery($connectionConfig);

            $pending = (clone $query)->whereNull('reserved_at')->where('available_at', '<=', $now)->count();
            $reserved = (clone $query)->whereNotNull('reserved_at')->count();
            $delayed = (clone $query)->whereNull('reserved_at')->where('available_at', '>', $now)->count();
            $oldest = (clone $query)->whereNull('reserved_at')->min('created_at');
            $oldestReserved = (clone $query)->whereNotNull('reserved_at')->min('reserved_at');

            if ($oldest !== null) {
                $oldestPendingAt = CarbonImmutable::createFromTimestamp((int) $oldest);
            }

            if ($oldestReserved !== null) {
                $oldestReservedAt = CarbonImmutable::createFromTimestamp((int) $oldestReserved);
            }
        }

        $failedDriver = (string) config('queue.failed.driver', 'database-uuids');
        $failedMonitorable = $this->failedMonitorable();
        $failed = null;
        $latestFailedAt = null;

        if ($failedMonitorable) {
            $failedQuery = $this->failedTableQuery();

            $failed = (clone $failedQuery)->count();
            $latest = (clone $failedQuery)->max('failed_at');

            if ($latest !== null) {
                $latestFailedAt = CarbonImmutable::parse((string) $latest);
            }
        }

        return [
            'connection' => $connectionName,
            'driver' => $driver,
            'queue' => $queueName,
            'retry_after' => $retryAfter,
            'database_queue' => $databaseQueue,
            'pending' => $pending,
            'reserved' => $reserved,
            'delayed' => $delayed,
            'oldest_pending_at' => $oldestPendingAt,
            'oldest_reserved_at' => $oldestReservedAt,
            'failed' => $failed,
            'latest_failed_at' => $latestFailedAt,
            'failed_driver' => $failedDriver,
            'failed_monitorable' => $failedMonitorable,
        ];
    }

    /**
     * The most recent failed jobs without exposing their raw payload.
     *
     * @return Collection<int, array{uuid: string, connection: string, queue: string, name: string, short_name: string, failed_at: CarbonImmutable|null, exception: string}>
     */
    public function recentFailedJobs(int $limit = self::RECENT_LIMIT): Collection
    {
        if (! $this->failedMonitorable()) {
            return collect();
        }

        $limit = max(1, min($limit, 200));

        return $this->failedTableQuery()
            ->orderByDesc('failed_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => $this->presentFailedJob($row))
            ->values();
    }

    /**
     * Push a failed job's stored payload back onto its queue, then remove the failed record.
     *
     * @return array{status: string, message: string, job: array<string, mixed>|null}
     */
    public function retryFailedJob(string $uuid): array
    {
        if (! $this->failedMonitorable()) {
            return $this->result('unsupported', 'Failed job actions require the database-uuids failed job driver.');
        }

        $row = $this->failedTableQuery()->where('uuid', $uuid)->first();

        if (! $row) {
            return $this->result('missing', 'Failed job not found.');
        }

        $job = $this->presentFailedJob($row);
        $connectionName = (string) $row->connection;
        $connectionConfig = config("queue.connections.{$connectionName}");

        if (! is_array($connectionConfig)) {
            return $this->result(
                'unconfigured_connection',
                "Queue connection [{$connectionName}] is not configured; the failed job was left unchanged.",
                $job,
            );
        }

        if (($connectionConfig['driver'] ?? null) === 'sync') {
            return $this->result(
                'unsupported_connection',
                'Refusing to retry a failed job on the sync queue inside a web request; use queue:retry from the command line instead.',
                $job,
            );
        }

        $payload = $this->preparePayload((string) $row->payload);

        if ($payload === null) {
            return $this->result(
                'invalid_payload',
                'The stored payload is not valid JSON; the failed job was left unchanged.',
                $job,
            );
        }

        try {
            Queue::connection($connectionName)->pushRaw($payload, (string) $row->queue);
        } catch (Throwable $e) {
            report($e);

            return $this->result(
                'push_failed',
                'The job could not be pushed back onto the queue; the failed record was left unchanged.',
                $job,
            );
        }

        $this->failedTableQuery()->where('uuid', $uuid)->delete();

        return $this->result(
            'retried',
            "Failed job {$job['name']} pushed back onto the {$connectionName} queue ({$job['queue']}). It will run only when a queue worker is running.",
            $job,
        );
    }

    /**
     * Remove a failed job record without re-running it.
     *
     * @return array{status: string, message: string, job: array<string, mixed>|null}
     */
    public function forgetFailedJob(string $uuid): array
    {
        if (! $this->failedMonitorable()) {
            return $this->result('unsupported', 'Failed job actions require the database-uuids failed job driver.');
        }

        $row = $this->failedTableQuery()->where('uuid', $uuid)->first();

        if (! $row) {
            return $this->result('missing', 'Failed job not found.');
        }

        $job = $this->presentFailedJob($row);
        $this->failedTableQuery()->where('uuid', $uuid)->delete();

        return $this->result(
            'forgotten',
            "Failed job record {$job['name']} removed from the failed log. The task was not completed.",
            $job,
        );
    }

    public function failedMonitorable(): bool
    {
        return (string) config('queue.failed.driver', 'database-uuids') === 'database-uuids';
    }

    /**
     * @return array{status: string, message: string, job: array<string, mixed>|null}
     */
    protected function result(string $status, string $message, ?array $job = null): array
    {
        return ['status' => $status, 'message' => $message, 'job' => $job];
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     */
    protected function jobsTableQuery(array $connectionConfig): Builder
    {
        $database = $connectionConfig['connection'] ?? null;

        return DB::connection(is_string($database) && $database !== '' ? $database : null)
            ->table((string) ($connectionConfig['table'] ?? 'jobs'));
    }

    protected function failedTableQuery(): Builder
    {
        $database = config('queue.failed.database');

        return DB::connection(is_string($database) && $database !== '' ? $database : null)
            ->table((string) config('queue.failed.table', 'failed_jobs'));
    }

    protected function preparePayload(string $payload): ?string
    {
        $decoded = json_decode($payload, true);

        if (! is_array($decoded)) {
            return null;
        }

        if (array_key_exists('attempts', $decoded)) {
            $decoded['attempts'] = 0;
        }

        // A job whose retry-until deadline already passed would fail again on the
        // next worker pass, so drop the stale deadline and let maxTries apply.
        if (isset($decoded['retryUntil']) && (int) $decoded['retryUntil'] <= now()->getTimestamp()) {
            unset($decoded['retryUntil']);
        }

        $encoded = json_encode($decoded);

        return $encoded === false ? null : $encoded;
    }

    /**
     * @return array{uuid: string, connection: string, queue: string, name: string, short_name: string, failed_at: CarbonImmutable|null, exception: string}
     */
    protected function presentFailedJob(object $row): array
    {
        $decoded = json_decode((string) $row->payload, true);
        $name = is_array($decoded) ? ($decoded['displayName'] ?? null) : null;

        if (! is_string($name) || trim($name) === '') {
            $commandName = is_array($decoded) ? data_get($decoded, 'data.commandName') : null;
            $name = is_string($commandName) && trim($commandName) !== '' ? $commandName : 'Unknown job';
        }

        $name = Str::limit($this->sanitizeText($name), 180, '...');
        $exception = $this->sanitizeText((string) $row->exception);
        $firstLine = preg_split('/\r\n|\r|\n/', trim($exception))[0] ?? '';
        $firstLine = Str::limit($firstLine, 180, '...');

        return [
            'uuid' => (string) $row->uuid,
            'connection' => (string) $row->connection,
            'queue' => (string) $row->queue,
            'name' => $name,
            'short_name' => class_basename($name),
            'failed_at' => $row->failed_at ? CarbonImmutable::parse((string) $row->failed_at) : null,
            'exception' => $firstLine !== '' ? $firstLine : 'No exception message recorded.',
        ];
    }

    protected function sanitizeText(string $value): string
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        return $value;
    }
}
