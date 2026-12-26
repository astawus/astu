@extends('layouts.app')

@section('title', 'Indicator definitions')
@section('header', 'Indicator definitions')
@section('subtitle', 'Configurable monitoring and evaluation indicator definitions. Observed values are computed from recorded school data using fixed metric keys; definitions, thresholds, units and data quality flags are configurable.')

@section('actions')
    <a href="{{ route('analytics.monitoring') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-clipboard2-pulse me-1" aria-hidden="true"></i>M&amp;E dashboard</a>
    <a href="{{ route('indicators.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Indicator records</a>
    @can('indicators.manage')
        @if ($storedCount > 0)
            <form method="POST" action="{{ route('indicators.definitions.restore') }}" data-confirm="Clear all custom indicator definitions and restore the built-in defaults?">
                @csrf
                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Restore default definitions</button>
            </form>
        @endif
        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#definitionCreateModal"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i>New definition</button>
    @endcan
@endsection

@section('content')
@php
    $catalogCodes = array_keys(\App\Models\IndicatorDefinition::defaultCatalog());
@endphp

@if ($errors->any())
    <div class="alert alert-danger" role="alert"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="alert alert-light border small" role="note">
    <div><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Built-in default definitions are available for every school. Saving a definition with an existing built-in code creates a school-level override; deleting an override restores the built-in default. Custom definitions use one of the fixed computed metric keys and are never evaluated as arbitrary formulas.</div>
    <div class="mt-1"><i class="bi bi-bullseye me-1" aria-hidden="true"></i>Performance thresholds are school-defined monitoring targets, not official policy standards. Default data quality is marked partial because values are derived from recorded school data and have not been externally verified.</div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-sliders" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['total'] }}</div><div class="stat-label">Effective definitions</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-toggle-on" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['active'] }}</div><div class="stat-label">Active on M&amp;E dashboard</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-pencil-square" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['stored'] }}</div><div class="stat-label">Stored custom / override rows</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['percent'] }}</div><div class="stat-label">Percentage indicators</div></div></div></div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-sliders me-1" aria-hidden="true"></i> Effective indicator definitions</span>
        <span class="badge-soft blue">{{ $definitions->count() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <caption class="visually-hidden">Effective indicator definitions with computation mapping, data quality, thresholds and status</caption>
            <thead>
                <tr>
                    <th scope="col">Indicator</th>
                    <th scope="col">Metric and calculation</th>
                    <th scope="col">Data source and responsibility</th>
                    <th scope="col">Data quality</th>
                    <th scope="col">Threshold</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($definitions as $definition)
                    @php
                        $isCustom = $definition->exists;
                        $isOverride = $isCustom && in_array($definition->code, $catalogCodes, true);
                        $sourceLabel = $isOverride ? 'Custom override' : ($isCustom ? 'Custom' : 'Built-in default');
                    @endphp
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $definition->name }}</div>
                            <code class="small">{{ $definition->code }}</code>
                            <div class="small text-muted">{{ $categories[$definition->category] ?? ucfirst((string) $definition->category) }}</div>
                        </td>
                        <td class="small">
                            <div><code>{{ $definition->metric_key }}</code></div>
                            @if ($definition->definition)
                                <div class="text-muted mt-1">{{ $definition->definition }}</div>
                            @endif
                            @if ($definition->numerator_label || $definition->denominator_label)
                                <div class="mt-1"><span class="text-muted">Numerator:</span> {{ $definition->numerator_label ?? '-' }}</div>
                                <div><span class="text-muted">Denominator:</span> {{ $definition->denominator_label ?? '-' }}</div>
                            @endif
                            @if ($definition->calculation_method)
                                <div class="mt-1"><span class="text-muted">Method:</span> {{ $definition->calculation_method }}</div>
                            @endif
                        </td>
                        <td class="small">
                            <div><span class="text-muted">Source:</span> {{ $definition->data_source ?? '-' }}</div>
                            <div><span class="text-muted">Period:</span> {{ $definition->reporting_period ?? '-' }}</div>
                            <div><span class="text-muted">Responsible unit:</span> {{ $definition->responsible_unit ?? '-' }}</div>
                            <div><span class="text-muted">Unit:</span> {{ $definition->unit }}</div>
                        </td>
                        <td><span class="badge-soft {{ ['verified' => 'green', 'estimated' => 'amber', 'partial' => 'amber', 'unverified' => 'red'][$definition->data_quality] ?? 'gray' }}">{{ ucfirst($definition->data_quality) }}</span></td>
                        <td class="small">
                            @if ($definition->performance_threshold !== null)
                                <div class="fw-semibold">{{ $definition->threshold_direction === 'at_most' ? 'At most' : 'At least' }} {{ number_format((float) $definition->performance_threshold, 2) }}{{ $definition->unit === 'percent' ? '%' : '' }}</div>
                            @else
                                <span class="text-muted">Not set</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge-soft {{ $definition->is_active ? 'green' : 'gray' }}">{{ $definition->is_active ? 'Active' : 'Inactive' }}</span>
                            <div class="small text-muted mt-1">{{ $sourceLabel }}</div>
                        </td>
                        <td class="text-end">
                            @can('indicators.manage')
                                <div class="d-flex gap-1 justify-content-end">
                                    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#definitionEdit-{{ $loop->index }}">{{ $isCustom ? 'Edit' : 'Customize' }}</button>
                                    @if ($isCustom)
                                        <form method="POST" action="{{ route('indicators.definitions.destroy', $definition) }}" data-confirm="Delete this custom indicator definition? The built-in default is shown again if one exists for that code.">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    @endif
                                </div>
                                <div class="modal fade text-start" id="definitionEdit-{{ $loop->index }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-lg">
                                        <form method="POST" action="{{ $isCustom ? route('indicators.definitions.update', $definition) : route('indicators.definitions.store') }}" class="modal-content">
                                            @csrf
                                            @if ($isCustom)
                                                @method('PUT')
                                            @endif
                                            <div class="modal-header">
                                                <h5 class="modal-title">{{ $isCustom ? 'Edit' : 'Customize' }} {{ $definition->name }}</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body row g-2">
                                                @if (! $isCustom)
                                                    <div class="col-12"><div class="alert alert-light border small mb-1">Saving creates a school-level override for <code>{{ $definition->code }}</code>. The observed value still uses the fixed computed metric key.</div></div>
                                                @endif
                                                @include('indicators.partials.definition-fields', [
                                                    'definition' => $definition,
                                                    'prefix' => 'def-'.$loop->index,
                                                    'useOld' => false,
                                                    'metrics' => $metrics,
                                                    'categories' => $categories,
                                                    'units' => $units,
                                                    'qualities' => $qualities,
                                                    'directions' => $directions,
                                                ])
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button class="btn btn-sm btn-primary">{{ $isCustom ? 'Save changes' : 'Save override' }}</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-sliders" aria-hidden="true"></i>No indicator definitions are available.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@can('indicators.manage')
    <div class="modal fade" id="definitionCreateModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="POST" action="{{ route('indicators.definitions.store') }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">New indicator definition</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body row g-2">
                    <div class="col-12"><div class="alert alert-light border small mb-1">Choose one of the fixed computed metric keys. The observed value is computed from recorded school data; the definition, method text, source, period, responsible unit, threshold, unit, data quality and active state are configurable.</div></div>
                    @include('indicators.partials.definition-fields', [
                        'definition' => $defaultBlank,
                        'prefix' => 'def-new',
                        'useOld' => true,
                        'metrics' => $metrics,
                        'categories' => $categories,
                        'units' => $units,
                        'qualities' => $qualities,
                        'directions' => $directions,
                    ])
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-sm btn-primary">Save definition</button>
                </div>
            </form>
        </div>
    </div>
@endcan
@endsection
