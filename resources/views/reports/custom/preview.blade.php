@extends('layouts.app')

@section('title', 'Preview: '.$definition->name)
@section('header', 'Preview: '.$definition->name)
@section('subtitle', $definition->typeLabel().' report · '.$definition->scheduleLabel().' snapshot schedule')

@section('actions')
    <a href="{{ route('reports.custom.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Custom reports</a>
    @can('reports.custom')
        <a href="{{ route('reports.custom.index', ['edit' => $definition->id]) }}#report-builder" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit</a>
    @endcan
    @can('reports.export')
        <div class="btn-group">
            <a href="{{ route('reports.custom.export', $definition) }}" class="btn btn-sm btn-primary"><i class="bi bi-filetype-csv me-1" aria-hidden="true"></i>Export CSV</a>
            <button type="button" class="btn btn-sm btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="visually-hidden">More export formats for {{ $definition->name }}</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('reports.custom.export', ['definition' => $definition, 'format' => 'xlsx']) }}"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Export Excel (XLSX)</a></li>
                <li><a class="dropdown-item" href="{{ route('reports.custom.export', ['definition' => $definition, 'format' => 'pdf']) }}"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Export PDF</a></li>
                <li><a class="dropdown-item" href="{{ route('reports.custom.export', ['definition' => $definition, 'format' => 'html']) }}"><i class="bi bi-file-earmark-code me-1" aria-hidden="true"></i>Export HTML</a></li>
            </ul>
        </div>
    @endcan
@endsection

@section('content')
<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-funnel me-1" aria-hidden="true"></i> Definition</div>
            <div class="card-body small">
                <dl class="row mb-0">
                    <dt class="col-5 text-muted">Report type</dt>
                    <dd class="col-7 fw-semibold">{{ $definition->typeLabel() }}</dd>
                    <dt class="col-5 text-muted">Schedule</dt>
                    <dd class="col-7">{{ $definition->scheduleLabel() }}</dd>
                    <dt class="col-5 text-muted">Snapshot format</dt>
                    <dd class="col-7">{{ $definition->snapshotFormatLabel() }}</dd>
                    <dt class="col-5 text-muted">Delivery</dt>
                    <dd class="col-7">{{ $definition->deliveryLabel() }}</dd>
                    @if ($definition->last_delivery_at)
                        <dt class="col-5 text-muted">Last delivery</dt>
                        <dd class="col-7">
                            <span class="badge-soft {{ in_array($definition->last_delivery_status, ['sent', 'queued', 'uploaded', 'accepted'], true) ? 'green' : ($definition->last_delivery_status === 'partial' ? 'amber' : 'red') }}">{{ $definition->deliveryStatusLabel() }}</span>
                            <div class="text-muted">{{ $definition->last_delivery_at->format('d M Y H:i') }}</div>
                            @if ($definition->last_delivery_error)
                                <div class="text-danger">{{ $definition->last_delivery_error }}</div>
                            @endif
                        </dd>
                    @endif
                    <dt class="col-5 text-muted">Matching rows</dt>
                    <dd class="col-7 fw-semibold">{{ number_format($preview['total']) }}</dd>
                    <dt class="col-5 text-muted">Created</dt>
                    <dd class="col-7">{{ $definition->created_at?->format('d M Y H:i') ?? '-' }}@if ($definition->creator) · {{ $definition->creator->name }}@endif</dd>
                    <dt class="col-5 text-muted">Last updated</dt>
                    <dd class="col-7">{{ $definition->updated_at?->format('d M Y H:i') ?? '-' }}@if ($definition->updater) · {{ $definition->updater->name }}@endif</dd>
                </dl>
                <hr>
                <div class="fw-semibold mb-1">Stored filters</div>
                @if ($filterLines === [])
                    <span class="text-muted">No filters (all records for this report type).</span>
                @else
                    <ul class="mb-0">
                        @foreach ($filterLines as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-camera me-1" aria-hidden="true"></i> Local {{ $definition->snapshotFormatLabel() }} snapshot</div>
            <div class="card-body small">
                @if ($definition->last_status === 'failed')
                    <div class="alert alert-warning mb-3" role="alert">
                        <div class="fw-semibold"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Last snapshot failed at {{ $definition->last_run_at?->format('d M Y H:i') }}</div>
                        <div>{{ $definition->last_error }}</div>
                    </div>
                @elseif ($snapshotAvailable)
                    <div class="mb-3">
                        <span class="badge-soft green">Snapshot available</span>
                        <div class="mt-2">Generated {{ $definition->last_run_at?->format('d M Y H:i') }} with {{ number_format($definition->last_row_count ?? 0) }} row(s).</div>
                        @can('reports.export')
                            <a href="{{ route('reports.custom.snapshot.download', $definition) }}" class="btn btn-sm btn-outline-secondary mt-2">
                                <i class="bi bi-download me-1" aria-hidden="true"></i>Download local snapshot
                            </a>
                        @endcan
                    </div>
                @else
                    <p class="text-muted mb-3">No local snapshot has been generated for this report yet.</p>
                @endif

                <p class="text-muted mb-3">
                    Snapshots are stored in this application's local storage in the definition's selected format ({{ $definition->snapshotFormatLabel() }}). Manual snapshots are never emailed or uploaded.
                    Scheduled snapshots run when <code>reports:run-scheduled</code> detects that a definition is due and are then delivered only when the definition has email and/or off-site delivery configured; delivery outcomes are recorded honestly.
                </p>

                @can('reports.custom')
                    <form method="POST" action="{{ route('reports.custom.snapshot', $definition) }}" data-confirm="Generate a new local {{ $definition->snapshotFormatLabel() }} snapshot for this report now?">
                        @csrf
                        <button class="btn btn-sm btn-outline-secondary" type="submit">
                            <i class="bi bi-camera me-1" aria-hidden="true"></i>{{ $snapshotAvailable || $definition->last_status === 'failed' ? 'Regenerate snapshot now' : 'Generate snapshot now' }}
                        </button>
                    </form>
                @endcan
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-table me-1" aria-hidden="true"></i> Dry-run preview</span>
        <span class="text-muted small">
            @if ($preview['total'] > count($preview['rows']))
                Showing the first {{ count($preview['rows']) }} of {{ number_format($preview['total']) }} matching row(s).
            @else
                Showing {{ count($preview['rows']) }} matching row(s).
            @endif
        </span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    @foreach ($preview['columns'] as $column)
                        <th scope="col">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($preview['rows'] as $row)
                    <tr>
                        @foreach ($row as $value)
                            <td>{{ $value }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ max(1, count($preview['columns'])) }}">
                            <x-empty-state icon="inbox">No records match this report definition.</x-empty-state>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-muted">
        Previews are read-only dry runs limited to the first 25 rows and never write a snapshot or change records. CSV exports stream all matching rows live from your school's records; XLSX, PDF and standalone HTML exports include all matching rows using the same filters.
    </div>
</div>
@endsection
