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
    <a href="{{ route('analytics.comparison', array_filter(['academic_year_id' => $year?->id])) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i>School comparison</a>
    <a href="{{ route('analytics.students.index', array_filter(['academic_year_id' => $year?->id])) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person-lines-fill me-1" aria-hidden="true"></i>Student monitoring</a>
    <a href="{{ route('analytics.monitoring', array_filter(['academic_year_id' => $year?->id])) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard2-pulse me-1" aria-hidden="true"></i>M&amp;E dashboard</a>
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
                    <p class="text-muted small mb-0">No model has been trained yet. A model uses historical published results, attendance, assignments, lesson and quiz activity to estimate the next assessment period. At least 8 student-period observations across two periods are required.</p>
                @else
                    @php($classification = is_array($latestModel->metrics['classification'] ?? null) ? $latestModel->metrics['classification'] : null)
                    @php($classificationTest = is_array($classification['test'] ?? null) ? $classification['test'] : null)
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Model</span><span class="fw-semibold text-end">{{ $latestModel->name }} v{{ $latestModel->version }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Level / type</span><span class="text-end">{{ \App\Models\PredictiveModel::LEVELS[$latestModel->level] ?? ucfirst(str_replace('_', ' ', (string) $latestModel->level)) }} · {{ ucfirst(str_replace('_', ' ', (string) $latestModel->model_type)) }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Trained / predicted</span><span class="text-end">{{ $latestModel->trained_at?->format('d M Y H:i') }}<br>{{ $latestModel->prediction_date?->format('d M Y H:i') }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Validation</span><span class="text-end">{{ \App\Models\PredictiveModel::VALIDATION_METHODS[$latestModel->validation_method] ?? ucfirst(str_replace('_', ' ', (string) $latestModel->validation_method)) }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Training period</span><span class="text-end">{{ $latestModel->training_period_start?->format('d M Y') ?? '—' }} – {{ $latestModel->training_period_end?->format('d M Y') ?? '—' }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Testing period</span><span class="text-end">{{ $latestModel->testing_period_start?->format('d M Y') ?? '—' }} – {{ $latestModel->testing_period_end?->format('d M Y') ?? '—' }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Sample size</span><span>{{ $latestModel->sample_size }} observations (train {{ $latestModel->train_size }} / test {{ $latestModel->test_size }})</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Test R²</span><span>{{ number_format((float) $latestModel->r_squared, 4) }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Test MAE</span><span>{{ number_format((float) $latestModel->mae, 2) }}</span></div>
                    <div class="d-flex justify-content-between small py-1"><span class="text-muted">Test RMSE</span><span>{{ number_format((float) $latestModel->rmse, 2) }}</span></div>
                    @if ($classificationTest)
                        <div class="d-flex justify-content-between small py-1"><span class="text-muted">Support classifier</span><span class="text-end">Accuracy {{ $classificationTest['accuracy'] !== null ? number_format((float) $classificationTest['accuracy'] * 100, 1).'%' : '—' }}@if (($classificationTest['roc_auc'] ?? null) !== null) · AUC {{ number_format((float) $classificationTest['roc_auc'], 3) }}@endif</span></div>
                    @else
                        <div class="small text-muted py-1">Support classifier was not fitted for this model.</div>
                    @endif
                    <hr>
                    <div class="small text-muted mb-2"><strong>Target:</strong> {{ $latestModel->target_label ?: ($latestModel->target ?: 'end-of-term average') }}</div>
                    <div class="small text-muted">{{ $latestModel->notes }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

@if ($latestModel)
    @php($metrics = is_array($latestModel->metrics) ? $latestModel->metrics : [])
    @php($testMetrics = is_array($metrics['test'] ?? null) ? $metrics['test'] : [])
    @php($trainMetrics = is_array($metrics['train'] ?? null) ? $metrics['train'] : [])
    @php($classification = is_array($metrics['classification'] ?? null) ? $metrics['classification'] : null)
    @php($classificationTest = is_array($classification['test'] ?? null) ? $classification['test'] : null)
    @php($featureLabels = is_array($featureLabels ?? null) ? $featureLabels : [])
    @php($evaluationRows = $evaluationPredictions->filter(fn ($prediction) => $prediction->actual_value !== null)->values())

    <div class="alert alert-warning small" role="note">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
        <strong>Advisory estimates, not decisions.</strong> Observed values are published examination results; estimated values are model outputs. Approximate intervals use ±1.96 × test RMSE and are not formal prediction intervals. Predictions must never independently determine admission, promotion, retention, punishment or graduation.
    </div>

    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-info-circle me-1" aria-hidden="true"></i> Model limitations and data quality</div>
        <div class="card-body">
            <p class="small mb-2">{{ $latestModel->limitations }}</p>
            <div class="small text-muted">
                Training observations: {{ $latestModel->train_size }} · Testing observations: {{ $latestModel->test_size }} · Validation method:
                {{ \App\Models\PredictiveModel::VALIDATION_METHODS[$latestModel->validation_method] ?? $latestModel->validation_method }}.
                @if ($latestModel->metadata['student_count'] ?? null)
                    Unique students in sample: {{ $latestModel->metadata['student_count'] }}.
                @endif
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-graph-up-arrow me-1" aria-hidden="true"></i> Historical and projected performance trend</div>
                <div class="card-body">
                    @if ($trend && ! empty($trend['sufficient']))
                        <canvas id="trendChart" height="150" role="img" aria-label="Average published score trend across periods with observed, fitted and next-period projected values" aria-describedby="trendChartData"></canvas>
                        <details class="small mt-2">
                            <summary>View chart data</summary>
                            <div class="table-responsive">
                                <table class="table table-sm mb-0" id="trendChartData">
                                    <caption>Observed, fitted and projected school performance trend</caption>
                                    <thead><tr><th scope="col">Period</th><th scope="col" class="text-end">Observed average (%)</th><th scope="col" class="text-end">Fitted trend (%)</th><th scope="col" class="text-end">Residual</th></tr></thead>
                                    <tbody>
                                        @foreach ($trend['labels'] as $index => $label)
                                            <tr>
                                                <td>{{ $label }}</td>
                                                <td class="text-end">{{ isset($trend['observed'][$index]) ? number_format((float) $trend['observed'][$index], 2) : '—' }}</td>
                                                <td class="text-end">{{ isset($trend['fitted'][$index]) ? number_format((float) $trend['fitted'][$index], 2) : '—' }}</td>
                                                <td class="text-end">{{ isset($trend['residuals'][$index]) ? number_format((float) $trend['residuals'][$index], 2) : '—' }}</td>
                                            </tr>
                                        @endforeach
                                        @if (! empty($trend['forecast']))
                                            <tr class="table-light">
                                                <td>{{ $trend['forecast']['label'] }}</td>
                                                <td class="text-end">—</td>
                                                <td class="text-end fw-semibold">{{ number_format((float) $trend['forecast']['value'], 2) }}</td>
                                                <td class="text-end">—</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </details>
                        <div class="small text-muted mt-2">Observed values are published results; fitted and projected values are trend estimates. R² {{ number_format((float) ($trend['r_squared'] ?? 0), 4) }} · Slope {{ number_format((float) ($trend['slope'] ?? 0), 4) }} points per period.</div>
                    @else
                        <p class="text-muted small mb-0">{{ $trend['message'] ?? 'Historical trend forecast is unavailable.' }}</p>
                        @if (! empty($trend['labels']))
                            <div class="table-responsive mt-2">
                                <table class="table table-sm mb-0">
                                    <caption>Observed school averages without a forecast</caption>
                                    <thead><tr><th scope="col">Period</th><th scope="col" class="text-end">Observed average (%)</th></tr></thead>
                                    <tbody>
                                        @foreach ($trend['labels'] as $index => $label)
                                            <tr><td>{{ $label }}</td><td class="text-end">{{ number_format((float) $trend['observed'][$index], 2) }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-bullseye me-1" aria-hidden="true"></i> Actual vs estimated and residuals</div>
                <div class="card-body">
                    @if ($evaluationRows->isNotEmpty())
                        <canvas id="actualPredictedChart" height="140" role="img" aria-label="Scatter chart comparing observed examination scores with estimated scores for training and testing observations" aria-describedby="evaluationTable"></canvas>
                        <canvas id="residualChart" height="120" role="img" aria-label="Bar chart of residuals, observed minus estimated score, for each evaluation observation" aria-describedby="evaluationTable"></canvas>
                    @else
                        <p class="text-muted small mb-0">No evaluated observations are stored for this model.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-table me-1" aria-hidden="true"></i> Evaluation observations: observed vs estimated</span>
                    <span class="badge-soft blue">{{ $evaluationRows->count() }} shown of {{ $evaluationCount }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0" id="evaluationTable">
                        <caption>Training and testing observations with observed target, estimated prediction, residual and advisory support signal</caption>
                        <thead><tr><th scope="col">Student</th><th scope="col">Period</th><th scope="col">Split</th><th scope="col" class="text-end">Observed actual</th><th scope="col" class="text-end">Estimated</th><th scope="col" class="text-end">Residual</th><th scope="col" class="text-end">Approx. interval</th><th scope="col">Advisory signal</th></tr></thead>
                        <tbody>
                            @forelse ($evaluationRows as $prediction)
                                <tr>
                                    <td class="small">{{ $prediction->student?->fullName() ?? $prediction->entity_label ?? '—' }}</td>
                                    <td class="small">{{ $prediction->target_period ?? '—' }}</td>
                                    <td class="small text-capitalize">{{ $prediction->split }}</td>
                                    <td class="text-end">{{ $prediction->actual_value !== null ? number_format((float) $prediction->actual_value, 1) : '—' }}</td>
                                    <td class="text-end">{{ number_format((float) $prediction->predicted_value, 1) }}</td>
                                    <td class="text-end">{{ $prediction->residual !== null ? number_format((float) $prediction->residual, 1) : '—' }}</td>
                                    <td class="text-end small">{{ $prediction->confidence_lower !== null && $prediction->confidence_upper !== null ? number_format((float) $prediction->confidence_lower, 1).'–'.number_format((float) $prediction->confidence_upper, 1) : '—' }}</td>
                                    <td class="small">{{ $prediction->classification_label ? ucfirst(str_replace('_', ' ', $prediction->classification_label)).' ('.number_format((float) $prediction->classification_probability * 100, 1).'%)' : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-muted small">No evaluation predictions stored for this model.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-graph-up me-1" aria-hidden="true"></i> Simple regression line</div>
                <div class="card-body">
                    @if ($regressionLine)
                        <canvas id="regressionLineChart" height="150" role="img" aria-label="Scatter chart of observed target scores against {{ $regressionLine['label'] }} with fitted simple regression line" aria-describedby="regressionTable"></canvas>
                        <details class="small mt-2">
                            <summary>View chart data</summary>
                            <div class="table-responsive">
                                <table class="table table-sm mb-0" id="regressionTable">
                                    <caption>Simple regression line for {{ $regressionLine['label'] }}</caption>
                                    <thead><tr><th scope="col">Observation</th><th scope="col" class="text-end">{{ $regressionLine['label'] }}</th><th scope="col" class="text-end">Observed score (%)</th></tr></thead>
                                    <tbody>
                                        @foreach ($regressionLine['points'] as $point)
                                            <tr><td class="small">{{ $point['label'] ?? 'Observation' }}</td><td class="text-end">{{ number_format((float) $point['x'], 1) }}</td><td class="text-end">{{ number_format((float) $point['y'], 1) }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                        <div class="small text-muted mt-2">y = {{ number_format((float) $regressionLine['intercept'], 3) }} + {{ number_format((float) $regressionLine['slope'], 4) }} × x · r {{ number_format((float) $regressionLine['r'], 4) }}@if ($regressionLine['r_squared'] !== null) · R² {{ number_format((float) $regressionLine['r_squared'], 4) }}@endif</div>
                    @else
                        <p class="text-muted small mb-0">A simple regression line is not available because no selected predictor has enough training variation and stored evaluation feature values.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-bar-chart me-1" aria-hidden="true"></i> Model fit diagnostics</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <caption>Training and testing regression and classification metrics</caption>
                            <thead><tr><th scope="col">Metric</th><th scope="col" class="text-end">Training</th><th scope="col" class="text-end">Testing</th></tr></thead>
                            <tbody>
                                <tr><td>R²</td><td class="text-end">{{ isset($trainMetrics['r_squared']) ? number_format((float) $trainMetrics['r_squared'], 4) : '—' }}</td><td class="text-end">{{ isset($testMetrics['r_squared']) ? number_format((float) $testMetrics['r_squared'], 4) : '—' }}</td></tr>
                                <tr><td>MAE</td><td class="text-end">{{ isset($trainMetrics['mae']) ? number_format((float) $trainMetrics['mae'], 2) : '—' }}</td><td class="text-end">{{ isset($testMetrics['mae']) ? number_format((float) $testMetrics['mae'], 2) : '—' }}</td></tr>
                                <tr><td>RMSE</td><td class="text-end">{{ isset($trainMetrics['rmse']) ? number_format((float) $trainMetrics['rmse'], 2) : '—' }}</td><td class="text-end">{{ isset($testMetrics['rmse']) ? number_format((float) $testMetrics['rmse'], 2) : '—' }}</td></tr>
                                <tr><td>Max error</td><td class="text-end">—</td><td class="text-end">{{ isset($testMetrics['max_error']) ? number_format((float) $testMetrics['max_error'], 2) : '—' }}</td></tr>
                                <tr><td>Median absolute error</td><td class="text-end">—</td><td class="text-end">{{ isset($testMetrics['median_absolute_error']) ? number_format((float) $testMetrics['median_absolute_error'], 2) : '—' }}</td></tr>
                                <tr><td>Mean bias (estimated − observed)</td><td class="text-end">—</td><td class="text-end">{{ isset($testMetrics['mean_bias']) ? number_format((float) $testMetrics['mean_bias'], 2) : '—' }}</td></tr>
                                @if ($classificationTest)
                                    <tr><td>Classification accuracy</td><td class="text-end">{{ isset($classification['train']['accuracy']) ? number_format((float) $classification['train']['accuracy'] * 100, 1).'%' : '—' }}</td><td class="text-end">{{ number_format((float) $classificationTest['accuracy'] * 100, 1) }}%</td></tr>
                                    <tr><td>Classification precision</td><td class="text-end">{{ isset($classification['train']['precision']) ? number_format((float) $classification['train']['precision'] * 100, 1).'%' : '—' }}</td><td class="text-end">{{ $classificationTest['precision'] !== null ? number_format((float) $classificationTest['precision'] * 100, 1).'%' : '—' }}</td></tr>
                                    <tr><td>Classification recall</td><td class="text-end">{{ isset($classification['train']['recall']) ? number_format((float) $classification['train']['recall'] * 100, 1).'%' : '—' }}</td><td class="text-end">{{ $classificationTest['recall'] !== null ? number_format((float) $classificationTest['recall'] * 100, 1).'%' : '—' }}</td></tr>
                                    <tr><td>Classification F1</td><td class="text-end">{{ isset($classification['train']['f1']) ? number_format((float) $classification['train']['f1'], 4) : '—' }}</td><td class="text-end">{{ $classificationTest['f1'] !== null ? number_format((float) $classificationTest['f1'], 4) : '—' }}</td></tr>
                                    <tr><td>ROC AUC</td><td class="text-end">{{ ($classification['train']['roc_auc'] ?? null) !== null ? number_format((float) $classification['train']['roc_auc'], 3) : '—' }}</td><td class="text-end">{{ ($classificationTest['roc_auc'] ?? null) !== null ? number_format((float) $classificationTest['roc_auc'], 3) : '—' }}</td></tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                    @if ($classificationTest)
                        <details class="small mt-2">
                            <summary>Support classifier confusion matrix (testing)</summary>
                            <p class="mb-1 mt-2">Positive class: {{ $classificationTest['positive_class'] }}. This is a support-screening signal, not a decision.</p>
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead><tr><th scope="col"></th><th scope="col" class="text-end">Predicted needs support</th><th scope="col" class="text-end">Predicted on track</th></tr></thead>
                                    <tbody>
                                        <tr><th scope="row">Observed needs support</th><td class="text-end">{{ $classificationTest['confusion_matrix']['tp'] }}</td><td class="text-end">{{ $classificationTest['confusion_matrix']['fn'] }}</td></tr>
                                        <tr><th scope="row">Observed on track</th><td class="text-end">{{ $classificationTest['confusion_matrix']['fp'] }}</td><td class="text-end">{{ $classificationTest['confusion_matrix']['tn'] }}</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-sliders me-1" aria-hidden="true"></i> Model variables and coefficients</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <caption>Selected predictors, coefficients, training correlations and simple regressions</caption>
                            <thead><tr><th scope="col">Variable</th><th scope="col" class="text-end">Coefficient</th><th scope="col" class="text-end">Correlation r</th><th scope="col" class="text-end">Simple slope</th></tr></thead>
                            <tbody>
                                <tr class="table-light"><td>Intercept</td><td class="text-end fw-semibold">{{ number_format((float) $latestModel->intercept, 4) }}</td><td class="text-end">—</td><td class="text-end">—</td></tr>
                                @forelse (($latestModel->features ?? []) as $feature)
                                    <tr>
                                        <td class="small">{{ $featureLabels[$feature] ?? ucfirst(str_replace('_', ' ', $feature)) }}</td>
                                        <td class="text-end">{{ number_format((float) ($latestModel->coefficients[$feature] ?? 0), 4) }}</td>
                                        <td class="text-end">{{ isset($latestModel->correlations[$feature]) ? number_format((float) $latestModel->correlations[$feature], 3) : '—' }}</td>
                                        <td class="text-end">{{ isset($latestModel->simple_regressions[$feature]['slope']) && $latestModel->simple_regressions[$feature]['slope'] !== null ? number_format((float) $latestModel->simple_regressions[$feature]['slope'], 4) : '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted small">No variables recorded for this model.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <details class="small mt-3">
                        <summary>Descriptive statistics for training sample</summary>
                        <div class="table-responsive mt-2">
                            <table class="table table-sm mb-0">
                                <caption>Training sample descriptive statistics</caption>
                                <thead><tr><th scope="col">Variable</th><th scope="col" class="text-end">n</th><th scope="col" class="text-end">Mean</th><th scope="col" class="text-end">Median</th><th scope="col" class="text-end">SD</th><th scope="col" class="text-end">Min</th><th scope="col" class="text-end">Max</th></tr></thead>
                                <tbody>
                                    @foreach (($latestModel->descriptive_statistics ?? []) as $field => $stat)
                                        <tr>
                                            <td class="small">{{ $field === 'target' ? 'Target: average score (%)' : ($featureLabels[$field] ?? ucfirst(str_replace('_', ' ', (string) $field))) }}</td>
                                            <td class="text-end">{{ $stat['count'] ?? 0 }}</td>
                                            <td class="text-end">{{ isset($stat['mean']) && $stat['mean'] !== null ? number_format((float) $stat['mean'], 2) : '—' }}</td>
                                            <td class="text-end">{{ isset($stat['median']) && $stat['median'] !== null ? number_format((float) $stat['median'], 2) : '—' }}</td>
                                            <td class="text-end">{{ isset($stat['std_dev']) && $stat['std_dev'] !== null ? number_format((float) $stat['std_dev'], 2) : '—' }}</td>
                                            <td class="text-end">{{ isset($stat['min']) && $stat['min'] !== null ? number_format((float) $stat['min'], 2) : '—' }}</td>
                                            <td class="text-end">{{ isset($stat['max']) && $stat['max'] !== null ? number_format((float) $stat['max'], 2) : '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                    <details class="small mt-2">
                        <summary>Simple regression diagnostics for all candidate variables</summary>
                        <div class="table-responsive mt-2">
                            <table class="table table-sm mb-0">
                                <caption>Simple linear regression of target score on each candidate variable</caption>
                                <thead><tr><th scope="col">Variable</th><th scope="col" class="text-end">Slope</th><th scope="col" class="text-end">Intercept</th><th scope="col" class="text-end">r</th><th scope="col" class="text-end">R²</th><th scope="col" class="text-end">n</th></tr></thead>
                                <tbody>
                                    @foreach (($latestModel->simple_regressions ?? []) as $field => $simple)
                                        <tr>
                                            <td class="small">{{ $featureLabels[$field] ?? ucfirst(str_replace('_', ' ', (string) $field)) }}</td>
                                            <td class="text-end">{{ isset($simple['slope']) && $simple['slope'] !== null ? number_format((float) $simple['slope'], 4) : '—' }}</td>
                                            <td class="text-end">{{ isset($simple['intercept']) && $simple['intercept'] !== null ? number_format((float) $simple['intercept'], 2) : '—' }}</td>
                                            <td class="text-end">{{ isset($simple['r']) && $simple['r'] !== null ? number_format((float) $simple['r'], 3) : '—' }}</td>
                                            <td class="text-end">{{ isset($simple['r_squared']) && $simple['r_squared'] !== null ? number_format((float) $simple['r_squared'], 3) : '—' }}</td>
                                            <td class="text-end">{{ $simple['sample_size'] ?? 0 }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-person-up me-1" aria-hidden="true"></i> Next-period student estimates</span>
                    <span class="badge-soft amber">Estimated, advisory only</span>
                </div>
                <div class="card-body border-bottom">
                    @if ($forecastPredictions->isNotEmpty())
                        <canvas id="confidenceIntervalChart" height="150" role="img" aria-label="Estimated next-period student scores with approximate lower and upper confidence bounds" aria-describedby="forecastEstimatesTable"></canvas>
                        <div class="small text-muted mt-2">Approximate intervals use &plusmn;1.96 &times; test RMSE. They are not formal prediction intervals.</div>
                    @else
                        <p class="text-muted small mb-0">No interval chart is available until a model has stored next-period estimates.</p>
                    @endif
                </div>
                <div class="table-responsive">
                    <table id="forecastEstimatesTable" class="table table-sm table-hover mb-0">
                        <caption>Student next-period estimated scores with approximate confidence intervals and advisory support signals</caption>
                        <thead><tr><th scope="col">Student</th><th scope="col">Class</th><th scope="col">Target period</th><th scope="col" class="text-end">Estimated score</th><th scope="col" class="text-end">Approx. interval</th><th scope="col">Advisory signal</th></tr></thead>
                        <tbody>
                            @forelse ($forecastPredictions as $prediction)
                                <tr>
                                    <td class="small">
                                        @if ($prediction->student)
                                            <a href="{{ route('analytics.students.show', $prediction->student) }}" class="text-decoration-none fw-semibold">{{ $prediction->student->fullName() }}</a>
                                        @else
                                            {{ $prediction->entity_label ?? '—' }}
                                        @endif
                                    </td>
                                    <td class="small">{{ trim(($prediction->gradeLevel?->name ?? '').' '.($prediction->section?->name ?? '')) ?: '—' }}</td>
                                    <td class="small">{{ $prediction->target_period ?? '—' }}</td>
                                    <td class="text-end">{{ number_format((float) $prediction->predicted_value, 1) }}</td>
                                    <td class="text-end small">{{ $prediction->confidence_lower !== null && $prediction->confidence_upper !== null ? number_format((float) $prediction->confidence_lower, 1).'–'.number_format((float) $prediction->confidence_upper, 1) : '—' }}</td>
                                    <td class="small">{{ $prediction->classification_label ? ucfirst(str_replace('_', ' ', $prediction->classification_label)).' ('.number_format((float) $prediction->classification_probability * 100, 1).'%)' : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-muted small">No student next-period estimates stored for this model.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Level estimates (grades, sections, subjects, courses, school)</div>
                <div class="card-body">
                    @forelse ($levelPredictions as $entityType => $rows)
                        <details class="mb-2">
                            <summary>{{ ucfirst(str_replace('_', ' ', $entityType)) }} estimates ({{ $rows->count() }})</summary>
                            <div class="table-responsive mt-2">
                                <table class="table table-sm mb-0">
                                    <caption>Estimated next-period averages by {{ str_replace('_', ' ', $entityType) }} compared with latest observed averages</caption>
                                    <thead><tr><th scope="col">{{ ucfirst(str_replace('_', ' ', $entityType)) }}</th><th scope="col" class="text-end">Estimated average</th><th scope="col" class="text-end">Latest observed average</th><th scope="col" class="text-end">Approx. interval</th><th scope="col" class="text-end">Students</th></tr></thead>
                                    <tbody>
                                        @foreach ($rows as $prediction)
                                            <tr>
                                                <td class="small">{{ $prediction->entity_label }}</td>
                                                <td class="text-end">{{ number_format((float) $prediction->predicted_value, 1) }}</td>
                                                <td class="text-end">{{ $prediction->actual_value !== null ? number_format((float) $prediction->actual_value, 1) : '—' }}</td>
                                                <td class="text-end small">{{ $prediction->confidence_lower !== null && $prediction->confidence_upper !== null ? number_format((float) $prediction->confidence_lower, 1).'–'.number_format((float) $prediction->confidence_upper, 1) : '—' }}</td>
                                                <td class="text-end">{{ $prediction->features['student_count'] ?? '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @empty
                        <p class="text-muted small mb-0">No level estimates stored for this model.</p>
                    @endforelse
                    <div class="small text-muted mt-2">Estimated averages aggregate student estimates; the latest observed average comes from the most recent period with published marks and is shown for context only.</div>
                </div>
            </div>
        </div>
    </div>

    @if ($models->count() > 1)
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-clock-history me-1" aria-hidden="true"></i> Model history</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <caption>Previously trained model versions</caption>
                    <thead><tr><th scope="col">Model</th><th scope="col">Validation</th><th scope="col" class="text-end">Sample</th><th scope="col" class="text-end">R²</th><th scope="col" class="text-end">MAE</th><th scope="col" class="text-end">RMSE</th><th scope="col">Trained</th></tr></thead>
                    <tbody>
                        @foreach ($models as $model)
                            <tr>
                                <td class="small">{{ $model->name }} <span class="text-muted">v{{ $model->version }}</span></td>
                                <td class="small">{{ \App\Models\PredictiveModel::VALIDATION_METHODS[$model->validation_method] ?? $model->validation_method }}</td>
                                <td class="text-end">{{ $model->sample_size }}</td>
                                <td class="text-end">{{ number_format((float) $model->r_squared, 4) }}</td>
                                <td class="text-end">{{ number_format((float) $model->mae, 2) }}</td>
                                <td class="text-end">{{ number_format((float) $model->rmse, 2) }}</td>
                                <td class="small">{{ $model->trained_at?->format('d M Y H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endif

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

    @if ($latestModel && $trend && ! empty($trend['sufficient']))
    const trendLabels = @json($trend['labels']);
    const trendObserved = @json($trend['observed']);
    const trendFitted = @json($trend['fitted']);
    const trendForecast = @json($trend['forecast'] ?? null);

    if (trendForecast) {
        trendLabels.push(trendForecast.label);
        trendObserved.push(null);
        trendFitted.push(null);
    }

    new Chart(document.getElementById('trendChart'), {
        type: 'line',
        data: {
            labels: trendLabels,
            datasets: [
                {
                    label: 'Observed average %',
                    data: trendObserved,
                    borderColor: '#2f6fed',
                    backgroundColor: 'rgba(47, 111, 237, 0.1)',
                    tension: 0.2,
                    spanGaps: false
                },
                {
                    label: 'Fitted linear trend %',
                    data: trendFitted,
                    borderColor: '#198754',
                    borderDash: [6, 4],
                    pointRadius: 0,
                    tension: 0
                },
                {
                    label: 'Next-period projected %',
                    data: trendLabels.map((label, index) => trendForecast && index === trendLabels.length - 1 ? trendForecast.value : null),
                    borderColor: '#f59f00',
                    backgroundColor: '#f59f00',
                    pointRadius: 5,
                    showLine: false
                }
            ]
        },
        options: {
            scales: { y: { beginAtZero: true, max: 100 } }
        }
    });
    @endif

    @if ($latestModel && $evaluationPredictions->isNotEmpty())
    const evaluationRows = @json($evaluationPredictions->filter(fn ($prediction) => $prediction->actual_value !== null)->map(fn ($prediction) => [
        'x' => (float) $prediction->actual_value,
        'y' => (float) $prediction->predicted_value,
    ])->values());
    const residualLabels = @json($evaluationPredictions->filter(fn ($prediction) => $prediction->actual_value !== null)->map(fn ($prediction) => ($prediction->student?->fullName() ?? $prediction->entity_label ?? 'Observation').' ('.$prediction->split.')')->values());
    const residualValues = @json($evaluationPredictions->filter(fn ($prediction) => $prediction->actual_value !== null)->map(fn ($prediction) => $prediction->residual !== null ? (float) $prediction->residual : null)->values());

    if (document.getElementById('actualPredictedChart')) {
        new Chart(document.getElementById('actualPredictedChart'), {
            type: 'scatter',
            data: {
                datasets: [
                    {
                        label: 'Observed observations',
                        data: evaluationRows,
                        backgroundColor: '#2f6fed'
                    },
                    {
                        label: 'Perfect agreement line',
                        type: 'line',
                        data: [{ x: 0, y: 0 }, { x: 100, y: 100 }],
                        borderColor: '#94a3b8',
                        borderDash: [5, 5],
                        pointRadius: 0,
                        fill: false
                    }
                ]
            },
            options: {
                scales: {
                    x: { min: 0, max: 100, title: { display: true, text: 'Observed actual score (%)' } },
                    y: { min: 0, max: 100, title: { display: true, text: 'Estimated score (%)' } }
                }
            }
        });
    }

    if (document.getElementById('residualChart')) {
        new Chart(document.getElementById('residualChart'), {
            type: 'bar',
            data: {
                labels: residualLabels,
                datasets: [{
                    label: 'Residual (observed minus estimated)',
                    data: residualValues,
                    backgroundColor: '#6f42c1',
                    borderRadius: 3
                }]
            },
            options: {
                plugins: { legend: { display: false } },
                scales: { y: { title: { display: true, text: 'Observed minus estimated (points)' } } }
            }
        });
    }
    @endif

    @if ($latestModel && $regressionLine)
    const regressionPoints = @json(collect($regressionLine['points'])->map(fn ($point) => ['x' => (float) $point['x'], 'y' => (float) $point['y']])->values());
    const regressionLinePoints = @json(array_map(fn ($point) => ['x' => (float) $point['x'], 'y' => (float) $point['y']], $regressionLine['line']));

    new Chart(document.getElementById('regressionLineChart'), {
        type: 'scatter',
        data: {
            datasets: [
                {
                    label: 'Observed observations',
                    data: regressionPoints,
                    backgroundColor: '#2f6fed'
                },
                {
                    label: 'Fitted simple regression',
                    type: 'line',
                    data: regressionLinePoints,
                    borderColor: '#f59f00',
                    pointRadius: 0,
                    fill: false
                }
            ]
        },
        options: {
            scales: {
                x: { title: { display: true, text: @json($regressionLine['label']) } },
                y: { min: 0, max: 100, title: { display: true, text: 'Observed score (%)' } }
            }
        }
    });
    @endif

    @if ($latestModel && $forecastPredictions->isNotEmpty())
    const intervalCanvas = document.getElementById('confidenceIntervalChart');

    if (intervalCanvas) {
        const intervalLabels = @json($forecastPredictions->map(fn ($prediction) => $prediction->student?->fullName() ?? $prediction->entity_label ?? 'Student')->values());
        const intervalEstimate = @json($forecastPredictions->pluck('predicted_value')->map(fn ($value) => (float) $value)->values());
        const intervalLower = @json($forecastPredictions->pluck('confidence_lower')->map(fn ($value) => $value !== null ? (float) $value : null)->values());
        const intervalUpper = @json($forecastPredictions->pluck('confidence_upper')->map(fn ($value) => $value !== null ? (float) $value : null)->values());

        new Chart(intervalCanvas, {
            type: 'line',
            data: {
                labels: intervalLabels,
                datasets: [
                    {
                        label: 'Estimated score %',
                        data: intervalEstimate,
                        borderColor: '#f59f00',
                        backgroundColor: 'rgba(245, 159, 0, 0.15)',
                        pointRadius: 3
                    },
                    {
                        label: 'Approximate lower bound %',
                        data: intervalLower,
                        borderColor: '#94a3b8',
                        borderDash: [5, 4],
                        pointRadius: 0,
                        fill: false
                    },
                    {
                        label: 'Approximate upper bound %',
                        data: intervalUpper,
                        borderColor: '#475569',
                        borderDash: [5, 4],
                        pointRadius: 0,
                        fill: false
                    }
                ]
            },
            options: {
                scales: { y: { beginAtZero: true, max: 100 } }
            }
        });
    }
    @endif
</script>
@endpush
