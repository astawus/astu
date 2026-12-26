@extends('layouts.app')

@section('title', 'Multi-school monitoring and evaluation')
@section('header', 'Multi-school monitoring & evaluation')
@section('subtitle', 'Computed monitoring indicators across schools using shared academic year and term names. Only aggregate figures are shown; individual students are never linked across schools.')

@section('actions')
    <a href="{{ route('platform.reports.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-graph-up me-1" aria-hidden="true"></i>Platform reports</a>
    <a href="{{ route('platform.reports.comparison') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i>School comparison</a>
    <a href="{{ route('platform.reports.predictions') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-cpu me-1" aria-hidden="true"></i>School predictions</a>
    <a href="{{ route('platform.schools.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-buildings me-1" aria-hidden="true"></i>Schools</a>
@endsection

@section('content')
@php
    $chartRows = $rows
        ->filter(fn ($row) => $row['school_performance'] !== null || $row['attendance_rate'] !== null || $row['exam_pass_rate'] !== null)
        ->values();
    $hasPlatformChart = $chartRows->isNotEmpty();
    $selectedHasMonitoringCharts = $selected_evaluation !== null && (
        ($selected_evaluation['matched'] && count($selected_evaluation['registration_trend']['labels'] ?? []) > 0)
        || collect($selected_evaluation['indicators'])->contains(fn ($indicator) => $indicator['available'] && $indicator['unit'] === 'percent' && $indicator['performance_threshold'] !== null)
    );
@endphp

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="platformMonitoringSchool">School</label>
                <select id="platformMonitoringSchool" name="school_id" class="form-select form-select-sm" aria-label="School">
                    <option value="">All schools</option>
                    @foreach ($schools as $schoolOption)
                        <option value="{{ $schoolOption->id }}" @selected((string) ($filters['school_id'] ?? '') === (string) $schoolOption->id)>{{ $schoolOption->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="platformMonitoringYear">Academic year name</label>
                <select id="platformMonitoringYear" name="academic_year_name" class="form-select form-select-sm" aria-label="Academic year name">
                    <option value="">All academic years</option>
                    @foreach ($year_names as $yearName)
                        <option value="{{ $yearName }}" @selected(($filters['academic_year_name'] ?? '') === $yearName)>{{ $yearName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="platformMonitoringTerm">Academic term name</label>
                <select id="platformMonitoringTerm" name="academic_term_name" class="form-select form-select-sm" aria-label="Academic term name">
                    <option value="">All terms</option>
                    @foreach ($term_names as $termName)
                        <option value="{{ $termName }}" @selected(($filters['academic_term_name'] ?? '') === $termName)>{{ $termName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-sm btn-primary flex-grow-1">Apply filter</button>
                <a href="{{ route('platform.reports.monitoring') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
        <div class="form-text mt-2">Academic years and terms are matched by name because each school has its own academic structure records. A school without a matching year or term name is shown with no data rather than silently merged with a different period. Selecting a single school shows its full indicator evaluation and charts below the cross-school overview.</div>
    </div>
</div>

@if (! empty($filters['academic_year_name']) || ! empty($filters['academic_term_name']))
    <div class="alert alert-light border small" role="status">
        <i class="bi bi-funnel me-1" aria-hidden="true"></i>
        Matching shared period: {{ $filters['academic_year_name'] ?: 'all academic years' }}@if (! empty($filters['academic_term_name'])), {{ $filters['academic_term_name'] }}@endif. Schools without a matching period name show no data.
    </div>
@endif

@if ($rows->isEmpty())
    <div class="alert alert-info" role="status">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        No schools match the selected filters.
    </div>
@elseif ($rows->every(fn ($row) => ! $row['has_data']))
    <div class="alert alert-info" role="status">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        No recorded school data matches the selected shared period names. Nothing has been estimated.
    </div>
@endif

<div class="alert alert-light border small" role="note">
    <i class="bi bi-bullseye me-1" aria-hidden="true"></i>
    {{ $threshold_note }} {{ $data_note }}
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-buildings" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['active_schools']) }}/{{ number_format($totals['schools']) }}</div><div class="stat-label">Active schools</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['students']) }}</div><div class="stat-label">Active students</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['attendance_rate'] !== null ? number_format((float) $totals['attendance_rate'], 1).'%' : '-' }}</div><div class="stat-label">Combined attendance rate</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-journal-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['exam_pass_rate'] !== null ? number_format((float) $totals['exam_pass_rate'], 1).'%' : '-' }}</div><div class="stat-label">Combined examination pass rate</div></div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-clipboard2-data" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['schools_with_data']) }}</div><div class="stat-label">Schools with observed data</div></div></div></div>
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-patch-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['meets_threshold']) }}</div><div class="stat-label">Indicator thresholds met across schools</div></div></div></div>
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-exclamation-diamond" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['below_threshold']) }}</div><div class="stat-label">Indicator thresholds missed across schools</div></div></div></div>
</div>

@if ($hasPlatformChart)
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i> School performance overview</div>
        <div class="card-body">
            <canvas
                id="platformMonitoringChart"
                role="img"
                aria-label="Observed school performance, attendance rate and examination pass rate by school"
                aria-describedby="platformMonitoringData"
            ></canvas>
            <details class="mt-3">
                <summary class="small text-muted">View chart data</summary>
                <div class="table-responsive mt-2">
                    <table id="platformMonitoringData" class="table table-sm table-hover mb-0">
                        <caption class="visually-hidden">Observed school performance, attendance and examination pass rates by school</caption>
                        <thead>
                            <tr>
                                <th scope="col">School</th>
                                <th scope="col">Period</th>
                                <th scope="col" class="text-end">School performance</th>
                                <th scope="col" class="text-end">Attendance rate</th>
                                <th scope="col" class="text-end">Examination pass rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($chartRows as $row)
                                <tr>
                                    <th scope="row">{{ $row['school']->name }}</th>
                                    <td>{{ $row['period_label'] }}</td>
                                    <td class="text-end">{{ $row['school_performance'] !== null ? number_format((float) $row['school_performance'], 1).'%' : '-' }}</td>
                                    <td class="text-end">{{ $row['attendance_rate'] !== null ? number_format((float) $row['attendance_rate'], 1).'%' : '-' }}</td>
                                    <td class="text-end">{{ $row['exam_pass_rate'] !== null ? number_format((float) $row['exam_pass_rate'], 1).'%' : '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </div>
@endif

@if ($rows->isNotEmpty())
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-table me-1" aria-hidden="true"></i> Cross-school indicator summary</div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <caption class="visually-hidden">Observed monitoring indicators and threshold counts by school</caption>
                <thead>
                    <tr>
                        <th scope="col">School</th>
                        <th scope="col">Period</th>
                        <th scope="col" class="text-end">Students</th>
                        <th scope="col" class="text-end">Attendance rate</th>
                        <th scope="col" class="text-end">Exam average</th>
                        <th scope="col" class="text-end">Pass rate</th>
                        <th scope="col" class="text-end">Promotion rate</th>
                        <th scope="col" class="text-end">Course completion</th>
                        <th scope="col" class="text-end">School performance</th>
                        <th scope="col" class="text-end">Indicators with data</th>
                        <th scope="col" class="text-end">Thresholds met / missed</th>
                        <th scope="col" class="text-end">Evaluation</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <th scope="row">
                                {{ $row['school']->name }}
                                @if ($row['school']->status !== 'active')
                                    <span class="badge-soft gray d-inline-block">{{ ucfirst($row['school']->status) }}</span>
                                @endif
                            </th>
                            <td class="small">{{ $row['period_label'] }}</td>
                            <td class="text-end">{{ number_format($row['students']) }}</td>
                            <td class="text-end">{{ $row['attendance_rate'] !== null ? number_format((float) $row['attendance_rate'], 1).'%' : '-' }}</td>
                            <td class="text-end">{{ $row['exam_average'] !== null ? number_format((float) $row['exam_average'], 1).'%' : '-' }}</td>
                            <td class="text-end">{{ $row['exam_pass_rate'] !== null ? number_format((float) $row['exam_pass_rate'], 1).'%' : '-' }}</td>
                            <td class="text-end">{{ $row['promotion_rate'] !== null ? number_format((float) $row['promotion_rate'], 1).'%' : '-' }}</td>
                            <td class="text-end">{{ $row['course_completion_rate'] !== null ? number_format((float) $row['course_completion_rate'], 1).'%' : '-' }}</td>
                            <td class="text-end">{{ $row['school_performance'] !== null ? number_format((float) $row['school_performance'], 1).'%' : '-' }}</td>
                            <td class="text-end">{{ number_format($row['with_data']) }} / {{ number_format($row['configured']) }}</td>
                            <td class="text-end">{{ number_format($row['meets']) }} / {{ number_format($row['below']) }}</td>
                            <td class="text-end">
                                <a href="{{ route('platform.reports.monitoring', array_filter(['school_id' => $row['school']->id, 'academic_year_name' => $filters['academic_year_name'], 'academic_term_name' => $filters['academic_term_name']])) }}" class="btn btn-sm btn-outline-secondary">Open evaluation</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if ($selected_evaluation !== null && $selected_school !== null)
    <h2 class="h5 mt-4">Indicator evaluation: {{ $selected_school->name }}</h2>
    @include('analytics.partials.monitoring-evaluation', ['evaluation' => $selected_evaluation])
@endif
@endsection

@if ($hasPlatformChart)
    @push('scripts')
        @if (! $selectedHasMonitoringCharts)
            <script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
        @endif
        <script nonce="@cspNonce">
            new Chart(document.getElementById('platformMonitoringChart'), {
                type: 'bar',
                data: {
                    labels: @json($chartRows->pluck('school')->pluck('name')),
                    datasets: [
                        { label: 'School performance %', data: @json($chartRows->pluck('school_performance')), backgroundColor: 'rgba(111,66,193,.7)' },
                        { label: 'Attendance rate %', data: @json($chartRows->pluck('attendance_rate')), backgroundColor: 'rgba(47,111,237,.7)' },
                        { label: 'Examination pass rate %', data: @json($chartRows->pluck('exam_pass_rate')), backgroundColor: 'rgba(25,135,84,.7)' }
                    ]
                },
                options: { scales: { y: { beginAtZero: true, max: 100 } } }
            });
        </script>
    @endpush
@endif
