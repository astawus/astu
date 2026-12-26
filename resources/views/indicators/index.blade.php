@extends('layouts.app')

@section('title', 'Educational indicators')
@section('header', 'Educational indicators')
@section('subtitle', 'Externally supplied indicators with explicit data quality flags. Computed indicators are available on the M&E dashboard.')

@section('actions')
    <a href="{{ route('analytics.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Analytics</a>
    <a href="{{ route('analytics.monitoring') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-clipboard2-pulse me-1" aria-hidden="true"></i>M&amp;E dashboard</a>
    <a href="{{ route('indicators.definitions.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-sliders me-1" aria-hidden="true"></i>Indicator definitions</a>
    @can('indicators.manage')
        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#indicatorCreateModal"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i>New indicator</button>
    @endcan
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-clipboard-data" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['total'] }}</div><div class="stat-label">Indicators</div></div></div></div>
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-patch-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['verified'] }}</div><div class="stat-label">Verified quality</div></div></div></div>
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-exclamation-diamond" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['flagged'] }}</div><div class="stat-label">Estimated / partial / unverified</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label">Search</label><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Code, name or period" aria-label="Search"></div>
            <div class="col-md-3">
                <label class="form-label">Data quality</label>
                <select name="data_quality" class="form-select form-select-sm" aria-label="Data quality">
                    <option value="">Any quality</option>
                    @foreach ($qualities as $quality)
                        <option value="{{ $quality }}" @selected(request('data_quality') === $quality)>{{ ucfirst($quality) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i> Indicator records</span>
        <span class="badge-soft blue">{{ $indicators->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Indicator</th><th scope="col" class="text-end">Value</th><th scope="col">Period</th><th scope="col">Source</th><th scope="col">Data quality</th><th scope="col" class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($indicators as $indicator)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $indicator->name }}</div>
                            <code class="small">{{ $indicator->code }}</code>
                            @if ($indicator->definition)<div class="small text-muted text-truncate iems-maxw-360">{{ $indicator->definition }}</div>@endif
                        </td>
                        <td class="text-end fw-semibold">
                            @if ($indicator->value === null)
                                -
                            @elseif ($indicator->unit === 'percent')
                                {{ number_format((float) $indicator->value, 1) }}%
                            @elseif ($indicator->unit === 'ratio')
                                {{ number_format((float) $indicator->value, 2) }}
                            @elseif ($indicator->unit === 'currency')
                                {{ number_format((float) $indicator->value, 2) }} ETB
                            @else
                                {{ number_format((float) $indicator->value, 0) }} {{ $indicator->unit }}
                            @endif
                            @if ($indicator->performance_threshold !== null)
                                <div class="small text-muted fw-normal">Threshold @if ($indicator->threshold_direction === 'at_most') &le; @else &ge; @endif {{ number_format((float) $indicator->performance_threshold, 2) }}{{ $indicator->unit === 'percent' ? '%' : '' }}</div>
                            @endif
                        </td>
                        <td class="small">{{ $indicator->period ?? '-' }}</td>
                        <td class="small">{{ $indicator->data_source ?? '-' }}</td>
                        <td><span class="badge-soft {{ ['verified' => 'green', 'estimated' => 'amber', 'partial' => 'amber', 'unverified' => 'red'][$indicator->data_quality] ?? 'gray' }}">{{ ucfirst($indicator->data_quality) }}</span></td>
                        <td class="text-end">
                            @can('indicators.manage')
                                <div class="d-flex gap-1 justify-content-end">
                                    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#indicatorEdit-{{ $indicator->id }}">Edit</button>
                                    <form method="POST" action="{{ route('indicators.destroy', $indicator) }}" data-confirm="Delete this indicator?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                </div>
                                <div class="modal fade text-start" id="indicatorEdit-{{ $indicator->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-lg">
                                        <form method="POST" action="{{ route('indicators.update', $indicator) }}" class="modal-content">
                                            @csrf @method('PUT')
                                            <div class="modal-header"><h5 class="modal-title">Edit {{ $indicator->name }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                                            <div class="modal-body row g-2">
                                                <div class="col-md-4"><label class="form-label">Code *</label><input name="code" value="{{ $indicator->code }}" class="form-control form-control-sm" required maxlength="40" aria-label="Code"></div>
                                                <div class="col-md-8"><label class="form-label">Name *</label><input name="name" value="{{ $indicator->name }}" class="form-control form-control-sm" required maxlength="150" aria-label="Name"></div>
                                                <div class="col-md-3"><label class="form-label">Value</label><input type="number" step="0.01" name="value" value="{{ $indicator->value }}" class="form-control form-control-sm" aria-label="Value"></div>
                                                <div class="col-md-3">
                                                    <label class="form-label">Unit *</label>
                                                    <select name="unit" class="form-select form-select-sm" required aria-label="Unit">
                                                        @foreach ($units as $unit)
                                                            <option value="{{ $unit }}" @selected($indicator->unit === $unit)>{{ ucfirst($unit) }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-3"><label class="form-label">Period</label><input name="period" value="{{ $indicator->period }}" class="form-control form-control-sm" maxlength="40" placeholder="e.g. 2026 Term 1" aria-label="Period"></div>
                                                <div class="col-md-3">
                                                    <label class="form-label">Data quality *</label>
                                                    <select name="data_quality" class="form-select form-select-sm" required aria-label="Data quality">
                                                        @foreach ($qualities as $quality)
                                                            <option value="{{ $quality }}" @selected($indicator->data_quality === $quality)>{{ ucfirst($quality) }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-6"><label class="form-label">Numerator label</label><input name="numerator_label" value="{{ $indicator->numerator_label }}" class="form-control form-control-sm" maxlength="150" aria-label="Numerator label"></div>
                                                <div class="col-md-6"><label class="form-label">Denominator label</label><input name="denominator_label" value="{{ $indicator->denominator_label }}" class="form-control form-control-sm" maxlength="150" aria-label="Denominator label"></div>
                                                <div class="col-md-6"><label class="form-label">Calculation method</label><input name="calculation_method" value="{{ $indicator->calculation_method }}" class="form-control form-control-sm" maxlength="200" aria-label="Calculation method"></div>
                                                <div class="col-md-6"><label class="form-label">Data source</label><input name="data_source" value="{{ $indicator->data_source }}" class="form-control form-control-sm" maxlength="150" aria-label="Data source"></div>
                                                <div class="col-md-4"><label class="form-label">Responsible unit</label><input name="responsible_unit" value="{{ $indicator->responsible_unit }}" class="form-control form-control-sm" maxlength="120" aria-label="Responsible unit"></div>
                                                <div class="col-md-4"><label class="form-label">Performance threshold</label><input type="number" step="0.01" name="performance_threshold" value="{{ $indicator->performance_threshold }}" class="form-control form-control-sm" aria-label="Performance threshold"></div>
                                                <div class="col-md-4">
                                                    <label class="form-label">Threshold direction</label>
                                                    <select name="threshold_direction" class="form-select form-select-sm" aria-label="Threshold direction">
                                                        @foreach ($thresholdDirections as $direction => $directionLabel)
                                                            <option value="{{ $direction }}" @selected(($indicator->threshold_direction ?: 'at_least') === $direction)>{{ $directionLabel }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-12"><label class="form-label">Definition</label><textarea name="definition" rows="2" class="form-control form-control-sm" maxlength="2000" aria-label="Definition">{{ $indicator->definition }}</textarea></div>
                                            </div>
                                            <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Save changes</button></div>
                                        </form>
                                    </div>
                                </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-clipboard-data" aria-hidden="true"></i>No indicators recorded for this school yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($indicators->hasPages())
        <div class="card-body py-2">{{ $indicators->links() }}</div>
    @endif
</div>

@can('indicators.manage')
    <div class="modal fade" id="indicatorCreateModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="POST" action="{{ route('indicators.store') }}" class="modal-content">
                @csrf
                <div class="modal-header"><h5 class="modal-title">New educational indicator</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body row g-2">
                    <div class="col-md-4"><label class="form-label">Code *</label><input name="code" value="{{ old('code') }}" class="form-control form-control-sm" required maxlength="40" placeholder="e.g. dropout_rate" aria-label="Code"></div>
                    <div class="col-md-8"><label class="form-label">Name *</label><input name="name" value="{{ old('name') }}" class="form-control form-control-sm" required maxlength="150" aria-label="Name"></div>
                    <div class="col-md-3"><label class="form-label">Value</label><input type="number" step="0.01" name="value" value="{{ old('value') }}" class="form-control form-control-sm" aria-label="Value"></div>
                    <div class="col-md-3">
                        <label class="form-label">Unit *</label>
                        <select name="unit" class="form-select form-select-sm" required aria-label="Unit">
                            @foreach ($units as $unit)
                                <option value="{{ $unit }}" @selected(old('unit') === $unit)>{{ ucfirst($unit) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3"><label class="form-label">Period</label><input name="period" value="{{ old('period') }}" class="form-control form-control-sm" maxlength="40" placeholder="e.g. 2026 Term 1" aria-label="Period"></div>
                    <div class="col-md-3">
                        <label class="form-label">Data quality *</label>
                        <select name="data_quality" class="form-select form-select-sm" required aria-label="Data quality">
                            @foreach ($qualities as $quality)
                                <option value="{{ $quality }}" @selected(old('data_quality') === $quality)>{{ ucfirst($quality) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Numerator label</label><input name="numerator_label" value="{{ old('numerator_label') }}" class="form-control form-control-sm" maxlength="150" aria-label="Numerator label"></div>
                    <div class="col-md-6"><label class="form-label">Denominator label</label><input name="denominator_label" value="{{ old('denominator_label') }}" class="form-control form-control-sm" maxlength="150" aria-label="Denominator label"></div>
                    <div class="col-md-6"><label class="form-label">Calculation method</label><input name="calculation_method" value="{{ old('calculation_method') }}" class="form-control form-control-sm" maxlength="200" aria-label="Calculation method"></div>
                    <div class="col-md-6"><label class="form-label">Data source</label><input name="data_source" value="{{ old('data_source') }}" class="form-control form-control-sm" maxlength="150" aria-label="Data source"></div>
                    <div class="col-md-4"><label class="form-label">Responsible unit</label><input name="responsible_unit" value="{{ old('responsible_unit') }}" class="form-control form-control-sm" maxlength="120" aria-label="Responsible unit"></div>
                    <div class="col-md-4"><label class="form-label">Performance threshold</label><input type="number" step="0.01" name="performance_threshold" value="{{ old('performance_threshold') }}" class="form-control form-control-sm" aria-label="Performance threshold"></div>
                    <div class="col-md-4">
                        <label class="form-label">Threshold direction</label>
                        <select name="threshold_direction" class="form-select form-select-sm" aria-label="Threshold direction">
                            @foreach ($thresholdDirections as $direction => $directionLabel)
                                <option value="{{ $direction }}" @selected(old('threshold_direction', 'at_least') === $direction)>{{ $directionLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12"><label class="form-label">Definition</label><textarea name="definition" rows="2" class="form-control form-control-sm" maxlength="2000" aria-label="Definition">{{ old('definition') }}</textarea></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Add indicator</button></div>
            </form>
        </div>
    </div>
@endcan
@endsection
