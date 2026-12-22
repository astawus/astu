@extends('layouts.app')

@section('title', 'Queue health')
@section('header', 'Queue health')
@section('subtitle', 'Monitor the configured queue connection and review failed jobs. Payloads are never displayed.')

@section('actions')
    @can('platform.reports.view')
        <a href="{{ route('platform.reports.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-graph-up me-1" aria-hidden="true"></i>Platform reports</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-cpu" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['pending'] ?? 'n/a' }}</div><div class="stat-label">Ready pending jobs</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-hourglass-split" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['reserved'] ?? 'n/a' }}</div><div class="stat-label">In progress</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-clock-history" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['delayed'] ?? 'n/a' }}</div><div class="stat-label">Delayed jobs</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon {{ ($summary['failed'] ?? 0) > 0 ? 'red' : 'green' }}"><i class="bi bi-exclamation-octagon" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['failed'] ?? 'n/a' }}</div><div class="stat-label">Failed jobs</div></div></div></div>
</div>

@if (! $summary['database_queue'])
    <div class="alert alert-warning small">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
        The default queue connection <code>{{ $summary['connection'] }}</code> uses the <strong>{{ $summary['driver'] }}</strong> driver, not the database queue. Pending job counts are available only when <code>QUEUE_CONNECTION=database</code>; set that value to monitor the <code>jobs</code> table.
    </div>
@endif

@if (! $summary['failed_monitorable'])
    <div class="alert alert-warning small">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
        Failed jobs are configured with the <strong>{{ $summary['failed_driver'] }}</strong> driver, not the <code>database-uuids</code> failed-job table. Failed jobs cannot be listed or managed from this screen.
    </div>
@endif

<div class="alert alert-light border small">
    <div class="d-flex flex-wrap gap-3">
        <span><i class="bi bi-hdd-network me-1" aria-hidden="true"></i>Connection: <strong>{{ $summary['connection'] }}</strong> ({{ $summary['driver'] }})</span>
        <span><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i>Queue: <strong>{{ $summary['queue'] }}</strong></span>
        <span><i class="bi bi-hourglass me-1" aria-hidden="true"></i>Retry after: {{ $summary['retry_after'] }} s</span>
        @if ($summary['oldest_pending_at'])
            <span><i class="bi bi-calendar-event me-1" aria-hidden="true"></i>Oldest waiting job: {{ $summary['oldest_pending_at']->format('d M Y H:i') }}</span>
        @endif
        @if ($summary['oldest_reserved_at'])
            <span><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Oldest reservation: {{ $summary['oldest_reserved_at']->format('d M Y H:i') }}</span>
        @endif
        @if ($summary['latest_failed_at'])
            <span><i class="bi bi-clock me-1" aria-hidden="true"></i>Latest failure: {{ $summary['latest_failed_at']->format('d M Y H:i') }}</span>
        @endif
    </div>
    <div class="mt-2">
        Queued work is processed only while a worker runs: <code>php artisan queue:work --sleep=3 --tries=1 --timeout=60</code>. Counts reflect the database queue tables at page load; failed-job retries push the stored payload back onto its queue and do not guarantee delivery or completion. <code>php artisan queue:health</code> runs every 15 minutes, logs warnings for stale pending, stuck reserved or failed jobs, and supports <code>--fail-on-warning</code> for external monitors.
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-exclamation-octagon me-1" aria-hidden="true"></i> Recent failed jobs</span>
        <span class="badge-soft {{ ($summary['failed'] ?? 0) > 0 ? 'red' : 'gray' }}">{{ $summary['failed'] ?? 0 }} failed</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Job</th>
                    <th scope="col">Queue</th>
                    <th scope="col">Connection</th>
                    <th scope="col">Failed at</th>
                    <th scope="col">Exception summary</th>
                    <th scope="col" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($failedJobs as $job)
                    <tr>
                        <td>
                            <div class="fw-semibold text-break">{{ $job['short_name'] }}</div>
                            <div class="small text-muted text-break">{{ $job['name'] }}</div>
                            <div class="small text-muted">UUID: <code>{{ $job['uuid'] }}</code></div>
                        </td>
                        <td><span class="badge-soft blue">{{ $job['queue'] }}</span></td>
                        <td><span class="badge-soft gray">{{ $job['connection'] }}</span></td>
                        <td class="small text-muted">{{ $job['failed_at']?->format('d M Y H:i') ?? 'n/a' }}</td>
                        <td class="small text-break">{{ $job['exception'] }}</td>
                        <td class="text-end">
                            <div class="d-flex justify-content-end gap-1 flex-wrap">
                                <form method="POST" action="{{ route('platform.queue.retry', $job['uuid']) }}" data-confirm="Push this failed job back onto its queue? A queue worker must run to process it.">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Retry</button>
                                </form>
                                <form method="POST" action="{{ route('platform.queue.forget', $job['uuid']) }}" data-confirm="Remove this failed job record? The task will not be completed.">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Forget</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-check2-circle" aria-hidden="true"></i>No failed jobs are recorded in the failed-job table.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($failedJobs->isNotEmpty() && ($summary['failed'] ?? 0) > $limit)
        <div class="card-body py-2 small text-muted">Showing the latest {{ $limit }} of {{ $summary['failed'] }} failed job(s).</div>
    @endif
</div>

<div class="alert alert-light border small mt-3">
    <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Raw job payloads and full stack traces are intentionally hidden to avoid exposing tenant data. Retrying pushes the stored payload with attempts reset to zero and clears any already-expired retry-until deadline; forgetting deletes only the failure record. Both actions are audited.
</div>
@endsection
