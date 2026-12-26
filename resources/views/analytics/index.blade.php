@extends('layouts.app')

@section('title', 'Monitoring & analytics')
@section('header', 'Monitoring, evaluation & analytics')
@section('subtitle', 'Live indicators sourced from enrolment, attendance, results, finance and LMS data.')

@section('actions')
    @if ($canTrain)
        <form method="POST" action="{{ route('analytics.train') }}" data-confirm="Train a regression model on the current school data? This creates a new model version.">
            @csrf
            <button class="btn btn-sm btn-primary"><i class="bi bi-cpu me-1" aria-hidden="true"></i>Train regression model</button>
        </form>
    @endif
    @can('reports.export')
        <a href="{{ route('reports.export', 'results') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1" aria-hidden="true"></i>Export results</a>
    @endcan
    <a href="{{ route('analytics.students.index', array_filter(['academic_year_id' => $year?->id])) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person-lines-fill me-1" aria-hidden="true"></i>Student monitoring</a>
    <a href="{{ route('indicators.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Educational indicators</a>
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Academic year</label>
                <select name="academic_year_id" class="form-select form-select-sm" data-auto-submit aria-label="Academic year">
                    @foreach ($years as $item)
                        <option value="{{ $item->id }}" @selected($year?->id == $item->id)>{{ $item->name }}{{ $item->is_current ? ' (current)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-8 small text-muted">
                <div>Indicators are computed from live records. Regression predictions are a screening signal, not a guarantee of future performance.</div>
                <div class="mt-1" data-analytics-freshness>
                    @if ($cacheFailed)
                        Analytics cache unavailable; computed live at {{ $computedAtDisplay }} and nothing was cached.
                    @elseif ($cacheTtl === 0)
                        Computed live at {{ $computedAtDisplay }} (analytics caching is disabled).
                    @elseif ($cached)
                        Cached result computed {{ $computedAtDisplay }}; cached aggregates can lag behind new records for up to {{ $cacheTtl }} seconds.
                    @else
                        Computed live at {{ $computedAtDisplay }} and cached for up to {{ $cacheTtl }} seconds.
                    @endif
                    @if ($cacheTtl > 0 && ! $cacheFailed)
                        <a href="{{ route('analytics.index', array_filter(['academic_year_id' => $year?->id, 'refresh' => 1])) }}" class="link-primary ms-1">Refresh now</a>
                    @endif
                </div>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    @foreach ($indicators as $indicator)
        <div class="col-sm-6 col-xl-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="stat-label">{{ $indicator['name'] }}</div>
                    <div class="fs-3 fw-bold iems-text-navy">
                        @if ($indicator['value'] === null)
                            —
                        @elseif ($indicator['unit'] === 'percent')
                            {{ $indicator['value'] }}%
                        @elseif ($indicator['unit'] === 'ratio')
                            {{ number_format($indicator['value'], 2) }}
                        @else
                            {{ number_format($indicator['value']) }}
                        @endif
                    </div>
                    <div class="small text-muted">{{ $indicator['definition'] }}</div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-graph-up me-1" aria-hidden="true"></i> Attendance rate by month</div>
            <div class="card-body">
                @if ($attendanceByMonth->isEmpty())
                    <p class="text-muted small mb-0">No attendance registers for this year yet.</p>
                @else
                    <canvas id="monthChart" height="150" role="img" aria-label="Attendance rate by month: {{ $attendanceByMonth->map(fn ($row) => ($row['month'] ?? 'Unknown').' '.($row['rate'] !== null ? $row['rate'].'%' : 'no data'))->implode(', ') }}" aria-describedby="monthChartData"></canvas>
                    <details class="small mt-2">
                        <summary>View chart data</summary>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0" id="monthChartData">
                                <caption>Attendance rate by month data</caption>
                                <thead><tr><th scope="col">Month</th><th scope="col" class="text-end">Rate</th><th scope="col" class="text-end">Records</th></tr></thead>
                                <tbody>
                                    @foreach ($attendanceByMonth as $row)
                                        <tr><td>{{ $row['month'] }}</td><td class="text-end">{{ $row['rate'] !== null ? $row['rate'].'%' : 'No data' }}</td><td class="text-end">{{ $row['records'] }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-people me-1" aria-hidden="true"></i> Enrolment by grade</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Grade</th><th scope="col" class="text-end">Students</th><th scope="col" class="text-end">Male</th><th scope="col" class="text-end">Female</th></tr></thead>
                    <tbody>
                        @forelse ($byGrade as $row)
                            <tr>
                                <td>{{ $row['grade'] }}</td>
                                <td class="text-end fw-semibold">{{ $row['students'] }}</td>
                                <td class="text-end">{{ $row['male'] }}</td>
                                <td class="text-end">{{ $row['female'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted small">No active enrolments for this year.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-journal-bookmark me-1" aria-hidden="true"></i> Subject performance (published results)</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Subject</th><th scope="col" class="text-end">Average %</th><th scope="col" class="text-end">Marks</th><th scope="col">Distribution</th></tr></thead>
                    <tbody>
                        @forelse ($subjectPerformance as $row)
                            <tr>
                                <td>{{ $row['subject'] }}</td>
                                <td class="text-end fw-semibold">{{ number_format($row['average'], 1) }}%</td>
                                <td class="text-end">{{ $row['marks'] }}</td>
                                <td class="iems-w-35pct">
                                    @php($averageWidth = (int) round(max(0, min(100, $row['average'])) / 5) * 5)
                                    <div class="progress iems-progress-8">
                                        <div class="progress-bar {{ $row['average'] >= 50 ? 'bg-success' : 'bg-danger' }} iems-w-pct-{{ $averageWidth }}" role="progressbar" aria-valuenow="{{ $averageWidth }}" aria-valuemin="0" aria-valuemax="100"></div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted small">No published results yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i> Finance by category</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Category</th><th scope="col" class="text-end">Billed</th><th scope="col" class="text-end">Collected</th><th scope="col" class="text-end">Outstanding</th><th scope="col" class="text-end">Collection</th></tr></thead>
                    <tbody>
                        @forelse ($finance as $row)
                            <tr>
                                <td class="text-capitalize">{{ str_replace('_', ' ', $row['category']) }}</td>
                                <td class="text-end">{{ number_format($row['billed'], 2) }}</td>
                                <td class="text-end text-success">{{ number_format($row['collected'], 2) }}</td>
                                <td class="text-end text-danger">{{ number_format($row['outstanding'], 2) }}</td>
                                <td class="text-end">{{ $row['billed'] > 0 ? round($row['collected'] / $row['billed'] * 100, 1) : 0 }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted small">No invoices yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i> Students at risk</span>
                <span class="badge-soft amber">{{ $risk->count() }} flagged</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th scope="col">Student</th><th scope="col">Class</th><th scope="col" class="text-end">Average</th><th scope="col" class="text-end">Attendance</th><th scope="col">Reasons</th></tr></thead>
                    <tbody>
                        @forelse ($risk as $row)
                            <tr>
                                <td>
                                    <a href="{{ route('results.student', $row['student_id']) }}" class="text-decoration-none fw-semibold">{{ $row['student_name'] }}</a>
                                    <div class="small text-muted">{{ $row['student_number'] }}</div>
                                </td>
                                <td class="small">{{ $row['grade'] }} {{ $row['section'] }}</td>
                                <td class="text-end">{{ $row['average'] !== null ? number_format($row['average'], 1).'%' : '—' }}</td>
                                <td class="text-end">{{ $row['attendance'] !== null ? number_format($row['attendance'], 1).'%' : '—' }}</td>
                                <td>
                                    @foreach ($row['reasons'] as $reason)
                                        <span class="badge-soft red d-inline-block mb-1">{{ $reason }}</span>
                                    @endforeach
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty-state"><i class="bi bi-shield-check" aria-hidden="true"></i>No students currently meet the risk criteria (average &lt; 50% or attendance &lt; 75%).</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-cpu me-1" aria-hidden="true"></i> Regression model</div>
            <div class="card-body">
                @if (! $latestModel)
                    <p class="text-muted small mb-0">No model has been trained yet. A model uses live attendance, previous results and LMS engagement to estimate end-of-term performance.</p>
                @else
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Model</span><span class="fw-semibold">{{ $latestModel->name }} v{{ $latestModel->version }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Trained</span><span>{{ $latestModel->trained_at?->format('d M Y H:i') }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Sample size</span><span>{{ $latestModel->sample_size }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">R²</span><span>{{ number_format((float) $latestModel->r_squared, 4) }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">MAE</span><span>{{ number_format((float) $latestModel->mae, 2) }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">RMSE</span><span>{{ number_format((float) $latestModel->rmse, 2) }}</span></div>
                    <hr>
                    <div class="small text-muted mb-2">Target: {{ $latestModel->target ?: 'end-of-term average' }}</div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th scope="col">Student</th><th scope="col" class="text-end">Predicted</th><th scope="col" class="text-end">Actual</th></tr></thead>
                            <tbody>
                                @forelse ($predictions as $prediction)
                                    <tr>
                                        <td class="small">{{ $prediction->student?->fullName() ?? '—' }}</td>
                                        <td class="text-end">{{ number_format((float) $prediction->predicted_value, 1) }}</td>
                                        <td class="text-end">{{ $prediction->actual_value !== null ? number_format((float) $prediction->actual_value, 1) : '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-muted small">No predictions stored for this model.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-collection-play me-1" aria-hidden="true"></i> LMS engagement</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-6 col-md-2"><div class="border rounded p-3 text-center"><div class="fs-4 fw-bold">{{ $lms['enrollments'] }}</div><div class="small text-muted">Enrolments</div></div></div>
            <div class="col-6 col-md-2"><div class="border rounded p-3 text-center"><div class="fs-4 fw-bold">{{ $lms['active'] }}</div><div class="small text-muted">Active</div></div></div>
            <div class="col-6 col-md-2"><div class="border rounded p-3 text-center"><div class="fs-4 fw-bold">{{ $lms['completed_lessons'] }}</div><div class="small text-muted">Lessons completed</div></div></div>
            <div class="col-6 col-md-2"><div class="border rounded p-3 text-center"><div class="fs-4 fw-bold">{{ $lms['quiz_attempts'] }}</div><div class="small text-muted">Quiz attempts</div></div></div>
            <div class="col-6 col-md-2"><div class="border rounded p-3 text-center"><div class="fs-4 fw-bold">{{ $lms['submissions'] }}</div><div class="small text-muted">Assignment submissions</div></div></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script nonce="@cspNonce">
    @if ($attendanceByMonth->isNotEmpty())
    new Chart(document.getElementById('monthChart'), {
        type: 'bar',
        data: {
            labels: @json($attendanceByMonth->pluck('month')),
            datasets: [{
                label: 'Attendance rate %',
                data: @json($attendanceByMonth->pluck('rate')),
                backgroundColor: '#2f6fed',
                borderRadius: 4
            }]
        },
        options: { scales: { y: { beginAtZero: true, max: 100 } }, plugins: { legend: { display: false } } }
    });
    @endif
</script>
@endpush
