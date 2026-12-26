@extends('layouts.app')

@section('title', 'Multi-school performance comparison')
@section('header', 'Multi-school performance comparison')
@section('subtitle', 'Observed school-level indicators across schools using shared academic year and term names. Only aggregate totals are shown; individual students are never linked across schools.')

@section('actions')
    <a href="{{ route('platform.reports.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-graph-up me-1" aria-hidden="true"></i>Platform reports</a>
    <a href="{{ route('platform.reports.predictions') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-cpu me-1" aria-hidden="true"></i>School predictions</a>
    <a href="{{ route('platform.reports.monitoring') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard2-pulse me-1" aria-hidden="true"></i>M&amp;E dashboard</a>
    <a href="{{ route('platform.schools.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-buildings me-1" aria-hidden="true"></i>Schools</a>
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="platformComparisonSchool">School</label>
                <select id="platformComparisonSchool" name="school_id" class="form-select form-select-sm">
                    <option value="">All schools</option>
                    @foreach ($schools as $schoolOption)
                        <option value="{{ $schoolOption->id }}" @selected((string) ($filters['school_id'] ?? '') === (string) $schoolOption->id)>{{ $schoolOption->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="platformComparisonYear">Academic year name</label>
                <select id="platformComparisonYear" name="academic_year_name" class="form-select form-select-sm">
                    <option value="">All academic years</option>
                    @foreach ($year_names as $yearName)
                        <option value="{{ $yearName }}" @selected(($filters['academic_year_name'] ?? '') === $yearName)>{{ $yearName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="platformComparisonTerm">Academic term name</label>
                <select id="platformComparisonTerm" name="academic_term_name" class="form-select form-select-sm">
                    <option value="">All terms</option>
                    @foreach ($term_names as $termName)
                        <option value="{{ $termName }}" @selected(($filters['academic_term_name'] ?? '') === $termName)>{{ $termName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-sm btn-primary flex-grow-1">Apply filter</button>
                <a href="{{ route('platform.reports.comparison') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
        <div class="form-text mt-2">Academic years and terms are matched by name because each school has its own academic structure records. A school without a matching year or term name is shown with no data rather than being silently merged with a different period.</div>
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

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-buildings" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['active_schools']) }}/{{ number_format($totals['schools']) }}</div><div class="stat-label">Active schools</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['students']) }}</div><div class="stat-label">Active students</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['attendance_rate'] !== null ? $totals['attendance_rate'].'%' : '-' }}</div><div class="stat-label">Combined attendance rate</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-person-x" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['absence_rate'] !== null ? $totals['absence_rate'].'%' : '-' }}</div><div class="stat-label">Combined absence rate</div></div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-journal-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['exam_average'] !== null ? $totals['exam_average'].'%' : '-' }}</div><div class="stat-label">Combined exam average</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-award" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['exam_pass_rate'] !== null ? $totals['exam_pass_rate'].'%' : '-' }}</div><div class="stat-label">Combined exam pass rate</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-arrow-up-right-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['promotion_rate'] !== null ? $totals['promotion_rate'].'%' : '-' }}</div><div class="stat-label">Combined promotion / graduation rate</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-mortarboard" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['course_completion_rate'] !== null ? $totals['course_completion_rate'].'%' : '-' }}</div><div class="stat-label">Combined LMS course completion</div></div></div></div>
</div>

@php
    $performanceChart = $rows->filter(fn ($row) => $row['attendance_rate'] !== null || $row['exam_average'] !== null || $row['promotion_rate'] !== null || $row['course_completion_rate'] !== null)->values();
    $scaleChart = $rows->filter(fn ($row) => $row['students'] > 0 || $row['lms_engagement'] > 0)->values();
    $hasCharts = $performanceChart->isNotEmpty() || $scaleChart->isNotEmpty();
@endphp

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i> School performance comparison</div>
    <div class="card-body">
        @if ($performanceChart->isNotEmpty())
            <canvas id="schoolPerformanceChart" role="img" aria-label="Attendance rate, examination average, promotion rate and course completion rate by school" aria-describedby="schoolPerformanceData"></canvas>
        @else
            <p class="text-muted small mb-0">No attendance, published examination, promotion or LMS completion data matches the selected filters.</p>
        @endif
        <details class="mt-3">
            <summary class="small text-muted">View chart data</summary>
            <div class="table-responsive mt-2">
                <table id="schoolPerformanceData" class="table table-sm table-hover mb-0">
                    <caption class="visually-hidden">School performance comparison data</caption>
                    <thead>
                        <tr>
                            <th scope="col">School</th>
                            <th scope="col">Period</th>
                            <th scope="col" class="text-end">Students</th>
                            <th scope="col" class="text-end">Attendance rate</th>
                            <th scope="col" class="text-end">Absence rate</th>
                            <th scope="col" class="text-end">Exam average</th>
                            <th scope="col" class="text-end">Exam pass rate</th>
                            <th scope="col" class="text-end">Promotion rate</th>
                            <th scope="col" class="text-end">Course completion</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row">{{ $row['school']->name }}</th>
                                <td class="small">{{ $row['period_label'] }}</td>
                                <td class="text-end">{{ number_format($row['students']) }}</td>
                                <td class="text-end">{{ $row['attendance_rate'] !== null ? $row['attendance_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['exam_average'] !== null ? $row['exam_average'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['exam_pass_rate'] !== null ? $row['exam_pass_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['promotion_rate'] !== null ? $row['promotion_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['course_completion_rate'] !== null ? $row['course_completion_rate'].'%' : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-people me-1" aria-hidden="true"></i> School population and LMS engagement</div>
    <div class="card-body">
        @if ($scaleChart->isNotEmpty())
            <canvas id="schoolEngagementChart" role="img" aria-label="Active students and LMS engagement events by school" aria-describedby="schoolEngagementData"></canvas>
        @else
            <p class="text-muted small mb-0">No active student or LMS engagement data matches the selected filters.</p>
        @endif
        <details class="mt-3">
            <summary class="small text-muted">View chart data</summary>
            <div class="table-responsive mt-2">
                <table id="schoolEngagementData" class="table table-sm table-hover mb-0">
                    <caption class="visually-hidden">School population and LMS engagement data</caption>
                    <thead>
                        <tr>
                            <th scope="col">School</th>
                            <th scope="col" class="text-end">Active students</th>
                            <th scope="col" class="text-end">Attendance records</th>
                            <th scope="col" class="text-end">Exam marks</th>
                            <th scope="col" class="text-end">LMS enrolments</th>
                            <th scope="col" class="text-end">Course completions</th>
                            <th scope="col" class="text-end">Lessons completed</th>
                            <th scope="col" class="text-end">Quiz attempts</th>
                            <th scope="col" class="text-end">Assignment submissions</th>
                            <th scope="col" class="text-end">LMS engagement events</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row">{{ $row['school']->name }}</th>
                                <td class="text-end">{{ number_format($row['students']) }}</td>
                                <td class="text-end">{{ number_format($row['attendance_records']) }}</td>
                                <td class="text-end">{{ number_format($row['exam_marks']) }}</td>
                                <td class="text-end">{{ number_format($row['lms_enrollments']) }}</td>
                                <td class="text-end">{{ number_format($row['course_completions']) }}</td>
                                <td class="text-end">{{ number_format($row['lessons_completed']) }}</td>
                                <td class="text-end">{{ number_format($row['quiz_attempts']) }}</td>
                                <td class="text-end">{{ number_format($row['assignment_submissions']) }}</td>
                                <td class="text-end">{{ number_format($row['lms_engagement']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-table me-1" aria-hidden="true"></i> Cross-school summary</span>
        <span class="badge-soft blue">{{ $rows->count() }} school(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <caption class="visually-hidden">Cross-school performance, progression and LMS comparison</caption>
            <thead>
                <tr>
                    <th scope="col">School</th>
                    <th scope="col">Status</th>
                    <th scope="col">Period</th>
                    <th scope="col" class="text-end">Students</th>
                    <th scope="col" class="text-end">Attendance rate</th>
                    <th scope="col" class="text-end">Absence rate</th>
                    <th scope="col" class="text-end">Exam average</th>
                    <th scope="col" class="text-end">Exam pass rate</th>
                    <th scope="col" class="text-end">Promotion rate</th>
                    <th scope="col" class="text-end">Course completion</th>
                    <th scope="col" class="text-end">LMS engagement</th>
                    <th scope="col">Data</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>
                            <a href="{{ route('platform.schools.show', $row['school']) }}" class="fw-semibold text-decoration-none">{{ $row['school']->name }}</a>
                            <div class="small text-muted">{{ $row['school']->code }}</div>
                        </td>
                        <td><span class="badge-soft {{ $row['school']->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($row['school']->status) }}</span></td>
                        <td class="small">{{ $row['period_label'] }}</td>
                        <td class="text-end">{{ number_format($row['students']) }}</td>
                        <td class="text-end">{{ $row['attendance_rate'] !== null ? $row['attendance_rate'].'%' : '-' }}</td>
                        <td class="text-end">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '-' }}</td>
                        <td class="text-end">{{ $row['exam_average'] !== null ? $row['exam_average'].'%' : '-' }}</td>
                        <td class="text-end">{{ $row['exam_pass_rate'] !== null ? $row['exam_pass_rate'].'%' : '-' }}</td>
                        <td class="text-end">{{ $row['promotion_rate'] !== null ? $row['promotion_rate'].'%' : '-' }}</td>
                        <td class="text-end">{{ $row['course_completion_rate'] !== null ? $row['course_completion_rate'].'%' : '-' }}</td>
                        <td class="text-end">{{ number_format($row['lms_engagement']) }}</td>
                        <td><span class="badge-soft {{ $row['has_data'] ? 'green' : 'gray' }}">{{ $row['has_data'] ? 'Recorded' : 'No data' }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="12"><div class="empty-state"><i class="bi bi-buildings" aria-hidden="true"></i>No schools match the selected filters.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="alert alert-light border small">
    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
    Platform totals aggregate data recorded by each school over the selected shared period names. Missing measures are shown as a dash rather than estimated. These observed comparisons are not predictions and are not a substitute for school-level statutory reporting.
</div>
@endsection

@push('scripts')
@if ($hasCharts)
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script nonce="@cspNonce">
    @if ($performanceChart->isNotEmpty())
    new Chart(document.getElementById('schoolPerformanceChart'), {
        type: 'bar',
        data: {
            labels: @json($performanceChart->map(fn ($row) => $row['school']->name)->values()),
            datasets: [
                { label: 'Attendance rate %', data: @json($performanceChart->pluck('attendance_rate')), backgroundColor: 'rgba(47,111,237,.7)' },
                { label: 'Exam average %', data: @json($performanceChart->pluck('exam_average')), backgroundColor: 'rgba(25,135,84,.7)' },
                { label: 'Promotion rate %', data: @json($performanceChart->pluck('promotion_rate')), backgroundColor: 'rgba(255,193,7,.7)' },
                { label: 'Course completion %', data: @json($performanceChart->pluck('course_completion_rate')), backgroundColor: 'rgba(111,66,193,.7)' }
            ]
        },
        options: { scales: { y: { beginAtZero: true, max: 100 } } }
    });
    @endif
    @if ($scaleChart->isNotEmpty())
    new Chart(document.getElementById('schoolEngagementChart'), {
        type: 'bar',
        data: {
            labels: @json($scaleChart->map(fn ($row) => $row['school']->name)->values()),
            datasets: [
                { label: 'Active students', data: @json($scaleChart->pluck('students')), backgroundColor: 'rgba(47,111,237,.7)' },
                { label: 'LMS engagement events', data: @json($scaleChart->pluck('lms_engagement')), backgroundColor: 'rgba(111,66,193,.7)' }
            ]
        },
        options: { scales: { y: { beginAtZero: true } } }
    });
    @endif
</script>
@endif
@endpush
