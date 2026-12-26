@extends('layouts.app')

@section('title', 'Multi-school performance predictions')
@section('header', 'Multi-school performance predictions')
@section('subtitle', 'Estimated next-period school averages from each school\'s latest independently trained model, shown separately from observed results.')

@section('actions')
    <a href="{{ route('platform.reports.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-graph-up me-1" aria-hidden="true"></i>Platform reports</a>
    <a href="{{ route('platform.reports.comparison') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i>School comparison</a>
    <a href="{{ route('platform.reports.monitoring') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard2-pulse me-1" aria-hidden="true"></i>M&amp;E dashboard</a>
    <a href="{{ route('platform.schools.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-buildings me-1" aria-hidden="true"></i>Schools</a>
@endsection

@section('content')
<div class="alert alert-warning border small" role="note">
    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
    <strong>Estimated results.</strong> Values below are model estimates, not observed scores. Each school keeps its own model, validation metadata and limitations; predictions are advisory only and must not independently determine admission, promotion, retention, punishment or graduation. Train or refresh a school model from that school's analytics dashboard.
</div>

@if (! $has_data)
    <div class="alert alert-info" role="status">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        No school-level forecasts have been stored yet. A school needs sufficient historical published results across at least two academic periods before its analytics model can be trained. Nothing has been estimated for schools without a trained model.
    </div>
@else
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-buildings" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['schools_with_forecasts']) }}</div><div class="stat-label">Schools with stored forecasts</div></div></div></div>
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['students']) }}</div><div class="stat-label">Students covered by forecasts</div></div></div></div>
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['average_predicted'] !== null ? number_format($totals['average_predicted'], 1).'%' : '-' }}</div><div class="stat-label">Weighted estimated average (next period)</div></div></div></div>
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-bullseye" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['average_actual'] !== null ? number_format($totals['average_actual'], 1).'%' : '-' }}</div><div class="stat-label">Weighted latest observed average</div></div></div></div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i> Estimated school averages for the next assessment period</div>
        <div class="card-body">
            <canvas id="multiSchoolForecastChart" role="img" aria-label="Estimated next-period average score by school compared with the latest observed average" aria-describedby="multiSchoolForecastData"></canvas>
            <details class="mt-3">
                <summary class="small text-muted">View chart data</summary>
                <div class="table-responsive mt-2">
                    <table id="multiSchoolForecastData" class="table table-sm table-hover mb-0">
                        <caption class="visually-hidden">Estimated and latest observed school averages</caption>
                        <thead>
                            <tr>
                                <th scope="col">School</th>
                                <th scope="col">Target period</th>
                                <th scope="col" class="text-end">Students</th>
                                <th scope="col" class="text-end">Estimated average</th>
                                <th scope="col" class="text-end">Latest observed average</th>
                                <th scope="col" class="text-end">Confidence lower</th>
                                <th scope="col" class="text-end">Confidence upper</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <th scope="row">{{ $row['school']->name }}</th>
                                    <td>{{ $row['forecast']->target_period }}</td>
                                    <td class="text-end">{{ number_format($row['student_count']) }}</td>
                                    <td class="text-end fw-semibold">{{ number_format($row['predicted_value'], 1) }}%</td>
                                    <td class="text-end">{{ $row['actual_value'] !== null ? number_format($row['actual_value'], 1).'%' : '-' }}</td>
                                    <td class="text-end">{{ $row['confidence_lower'] !== null ? number_format($row['confidence_lower'], 1).'%' : '-' }}</td>
                                    <td class="text-end">{{ $row['confidence_upper'] !== null ? number_format($row['confidence_upper'], 1).'%' : '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-table me-1" aria-hidden="true"></i> Stored school forecast models</div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <caption class="visually-hidden">School forecast models, validation metadata and limitations</caption>
                <thead>
                    <tr>
                        <th scope="col">School</th>
                        <th scope="col">Model / version</th>
                        <th scope="col">Validation</th>
                        <th scope="col" class="text-end">Sample size</th>
                        <th scope="col" class="text-end">Test R&sup2;</th>
                        <th scope="col" class="text-end">Test MAE</th>
                        <th scope="col" class="text-end">Test RMSE</th>
                        <th scope="col">Prediction date</th>
                        <th scope="col">Result</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>
                                <a href="{{ route('platform.schools.show', $row['school']) }}" class="fw-semibold text-decoration-none">{{ $row['school']->name }}</a>
                                <div class="small text-muted">{{ $row['school']->code }}</div>
                            </td>
                            <td>
                                {{ $row['model']->name }}
                                <div class="small text-muted">v{{ $row['model']->version }}</div>
                            </td>
                            <td class="small">{{ \App\Models\PredictiveModel::VALIDATION_METHODS[$row['model']->validation_method] ?? ucfirst(str_replace('_', ' ', (string) $row['model']->validation_method)) }}</td>
                            <td class="text-end">{{ number_format($row['model']->sample_size) }}</td>
                            <td class="text-end">{{ $row['model']->r_squared !== null ? number_format((float) $row['model']->r_squared, 4) : '-' }}</td>
                            <td class="text-end">{{ $row['model']->mae !== null ? number_format((float) $row['model']->mae, 2) : '-' }}</td>
                            <td class="text-end">{{ $row['model']->rmse !== null ? number_format((float) $row['model']->rmse, 2) : '-' }}</td>
                            <td class="small">{{ $row['model']->prediction_date?->format('d M Y H:i') ?? '-' }}</td>
                            <td><span class="badge-soft amber">Estimated</span></td>
                        </tr>
                        @if ($row['model']->limitations)
                            <tr>
                                <th scope="row" class="small text-muted fw-normal">Limitations</th>
                                <td colspan="8" class="small text-muted">{{ $row['model']->limitations }}</td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection

@if ($has_data)
    @push('scripts')
        <script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
        <script nonce="@cspNonce">
            new Chart(document.getElementById('multiSchoolForecastChart'), {
                type: 'bar',
                data: {
                    labels: @json($rows->map(fn ($row) => $row['school']->name)->values()),
                    datasets: [
                        { label: 'Estimated next-period average %', data: @json($rows->pluck('predicted_value')), backgroundColor: 'rgba(255,193,7,.75)' },
                        { label: 'Latest observed average %', data: @json($rows->pluck('actual_value')), backgroundColor: 'rgba(47,111,237,.7)' }
                    ]
                },
                options: { scales: { y: { beginAtZero: true, max: 100 } } }
            });
        </script>
    @endpush
@endif
