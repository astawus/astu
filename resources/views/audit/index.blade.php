@extends('layouts.app')

@section('title', 'Audit trail')
@section('header', 'Audit trail')
@section('subtitle', 'Every sensitive action recorded with actor, target and timestamp.')

@section('actions')
    @can('audit.export')
        <a href="{{ route('audit.export', request()->query()) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-download me-1" aria-hidden="true"></i>Export CSV</a>
    @endcan
    @can('settings.manage')
        <a href="{{ route('settings.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-gear me-1" aria-hidden="true"></i>Settings</a>
    @endcan
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Search</label>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Description or model" aria-label="Search">
            </div>
            <div class="col-md-3">
                <label class="form-label">Action</label>
                <select name="action" class="form-select form-select-sm" aria-label="Action">
                    <option value="">All actions</option>
                    @foreach ($actionGroups as $action)
                        <option value="{{ $action }}" @selected(request('action') === $action)>{{ $action }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">User</label>
                <select name="user_id" class="form-select form-select-sm" aria-label="User">
                    <option value="">Any user</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected((string) request('user_id') === (string) $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">From</label>
                <input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm" aria-label="From">
            </div>
            <div class="col-md-2">
                <label class="form-label">To</label>
                <input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm" aria-label="To">
            </div>
            <div class="col-12 d-flex gap-2">
                <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                <a href="{{ route('audit.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-shield-check me-1" aria-hidden="true"></i> Recorded actions</span>
        <span class="badge-soft blue">{{ $logs->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">When</th>
                    <th scope="col">Actor</th>
                    <th scope="col">Action</th>
                    <th scope="col">Description</th>
                    <th scope="col">Target</th>
                    @if ($isPlatform)
                        <th scope="col">School</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td class="small text-nowrap">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                        <td class="small">
                            <div class="fw-semibold">{{ $log->user?->name ?? 'System' }}</div>
                            @if ($log->user?->email)
                                <div class="text-muted">{{ $log->user->email }}</div>
                            @endif
                        </td>
                        <td><code class="small">{{ $log->action }}</code></td>
                        <td class="small">{{ $log->description ?? '—' }}</td>
                        <td class="small text-muted">
                            @if ($log->model_type)
                                {{ class_basename($log->model_type) }}@if ($log->model_id) #{{ $log->model_id }}@endif
                            @else
                                —
                            @endif
                        </td>
                        @if ($isPlatform)
                            <td class="small">{{ $log->school?->name ?? 'Platform' }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $isPlatform ? 6 : 5 }}"><div class="empty-state"><i class="bi bi-shield-check" aria-hidden="true"></i>No audit entries match this filter.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($logs->hasPages())
        <div class="card-body py-2">{{ $logs->links() }}</div>
    @endif
</div>

<div class="alert alert-light border small mt-3">
    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Audit entries are append-only from the application. Deleting a database record through SQL outside the application is not recorded here; use database backups for forensic recovery. The scheduled <code>audit:prune</code> command removes entries older than {{ $retentionDays }} days (retention is configurable via <code>AUDIT_RETENTION_DAYS</code>), records the prune itself as <code>system.audit_pruned</code>, and CSV exports are recorded as <code>audit.exported</code>. Exports return up to {{ number_format($exportMaxRows) }} matching rows per file (<code>AUDIT_EXPORT_MAX_ROWS</code>); for larger result sets narrow the filters or follow the <code>X-IEMS-Export-Next-After-Id</code> response header with <code>after_id</code>.
</div>
@endsection
