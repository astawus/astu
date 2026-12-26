@php
    $indicators = collect($evaluation['indicators']);
    $registrationTrend = $evaluation['registration_trend'];
    $registrationLabels = $registrationTrend['labels'] ?? [];
    $registrationValues = $registrationTrend['values'] ?? [];
    $hasRegistrationChart = $evaluation['matched'] && count($registrationLabels) > 0;
    $thresholdIndicators = $indicators
        ->filter(fn ($indicator) => $indicator['available'] && $indicator['unit'] === 'percent' && $indicator['performance_threshold'] !== null)
        ->values();
    $hasThresholdChart = $thresholdIndicators->isNotEmpty();
    $hasMonitoringCharts = $hasRegistrationChart || $hasThresholdChart;
    $qualityClasses = ['verified' => 'green', 'estimated' => 'amber', 'partial' => 'amber', 'unverified' => 'red'];
    $statusClasses = ['meets' => 'green', 'below' => 'red', 'above' => 'red', 'no_threshold' => 'blue', 'no_data' => 'gray'];
    $formatNumber = fn ($number) => rtrim(rtrim(number_format((float) $number, 2, '.', ''), '0'), '.');
@endphp

@if (! $evaluation['matched'])
    <div class="alert alert-warning" role="status">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
        No academic year or term matches the selected shared period names. Indicators are shown without data rather than using a different period.
    </div>
@elseif (! $evaluation['has_data'])
    <div class="alert alert-info" role="status">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        No recorded enrollment, attendance, published examination, progression, LMS or teacher assignment data matches the selected filters ({{ $evaluation['period_label'] }}). Indicators are shown as no data rather than estimated.
    </div>
@endif

<div class="alert alert-light border small" role="note">
    <div><i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ $evaluation['data_note'] }}</div>
    <div class="mt-1"><i class="bi bi-bullseye me-1" aria-hidden="true"></i>{{ $evaluation['threshold_note'] }}</div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-sliders" aria-hidden="true"></i></div>
            <div><div class="stat-value">{{ number_format($evaluation['stats']['configured']) }}</div><div class="stat-label">Configured indicators</div></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-clipboard2-data" aria-hidden="true"></i></div>
            <div><div class="stat-value">{{ number_format($evaluation['stats']['with_data']) }}</div><div class="stat-label">With observed data ({{ number_format($evaluation['stats']['no_data']) }} no data)</div></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-patch-check" aria-hidden="true"></i></div>
            <div><div class="stat-value">{{ number_format($evaluation['stats']['meets']) }}</div><div class="stat-label">Meet configured thresholds</div></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon red"><i class="bi bi-exclamation-diamond" aria-hidden="true"></i></div>
            <div><div class="stat-value">{{ number_format($evaluation['stats']['below']) }}</div><div class="stat-label">Below or above configured thresholds</div></div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header">
        <i class="bi bi-clipboard-data me-1" aria-hidden="true"></i> Indicator evaluation for {{ $evaluation['school']->name }} ({{ $evaluation['period_label'] }})
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <caption class="visually-hidden">Configured indicator definitions, observed values, data quality and threshold status for {{ $evaluation['school']->name }}</caption>
            <thead>
                <tr>
                    <th scope="col">Indicator</th>
                    <th scope="col">Definition and method</th>
                    <th scope="col" class="text-end">Observed value</th>
                    <th scope="col">Threshold and status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($indicators as $indicator)
                    <tr>
                        <th scope="row">
                            <div class="fw-semibold">{{ $indicator['name'] }}</div>
                            <code class="small">{{ $indicator['code'] }}</code>
                            <div class="small text-muted">{{ $indicator['category_label'] }}</div>
                        </th>
                        <td class="small">
                            @if (! empty($indicator['definition']))
                                <div class="mb-1">{{ $indicator['definition'] }}</div>
                            @endif
                            <div><span class="text-muted">Numerator:</span> {{ $indicator['numerator_label'] ?? '-' }}</div>
                            <div><span class="text-muted">Denominator:</span> {{ $indicator['denominator_label'] ?? '-' }}</div>
                            <div><span class="text-muted">Calculation method:</span> {{ $indicator['calculation_method'] ?? '-' }}</div>
                            <div><span class="text-muted">Data source:</span> {{ $indicator['data_source'] ?? '-' }}</div>
                            <div><span class="text-muted">Reporting period:</span> {{ $indicator['reporting_period'] ?? '-' }}</div>
                            <div><span class="text-muted">Responsible unit:</span> {{ $indicator['responsible_unit'] ?? '-' }}</div>
                        </td>
                        <td class="text-end">
                            <div class="fw-semibold">{{ $indicator['display_value'] }}</div>
                            @if ($indicator['available'] && $indicator['numerator'] !== null)
                                <div class="small text-muted">
                                    {{ $formatNumber($indicator['numerator']) }}@if ($indicator['denominator'] !== null) / {{ $formatNumber($indicator['denominator']) }}@endif
                                </div>
                            @endif
                            <div class="mt-1"><span class="badge-soft {{ $qualityClasses[$indicator['data_quality']] ?? 'gray' }}">{{ ucfirst($indicator['data_quality']) }} quality</span></div>
                        </td>
                        <td>
                            <div><span class="badge-soft {{ $statusClasses[$indicator['threshold_status']] ?? 'gray' }}">{{ $indicator['threshold_status_label'] }}</span></div>
                            <div class="small mt-1">Threshold: {{ $indicator['threshold_label'] }}</div>
                            @if (! empty($indicator['detail']))
                                <div class="small text-muted mt-1">{{ $indicator['detail'] }}</div>
                            @endif
                            @if (! $indicator['available'] && ! empty($indicator['unavailable_reason']))
                                <div class="small text-muted mt-1">{{ $indicator['unavailable_reason'] }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">
                            <div class="empty-state"><i class="bi bi-sliders" aria-hidden="true"></i>No active indicator definitions are configured for this school.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if ($hasRegistrationChart)
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-graph-up me-1" aria-hidden="true"></i> Student registration trend</div>
        <div class="card-body">
            <canvas
                id="monitoringRegistrationChart"
                role="img"
                aria-label="Monthly student registration counts from {{ $registrationTrend['from'] }} to {{ $registrationTrend['to'] }}"
                aria-describedby="monitoringRegistrationData"
            ></canvas>
            <details class="mt-3">
                <summary class="small text-muted">View chart data</summary>
                <div class="table-responsive mt-2">
                    <table id="monitoringRegistrationData" class="table table-sm table-hover mb-0">
                        <caption class="visually-hidden">Monthly student registration data for {{ $evaluation['school']->name }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">Month</th>
                                <th scope="col" class="text-end">Registrations</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($registrationLabels as $index => $label)
                                <tr>
                                    <th scope="row">{{ $label }}</th>
                                    <td class="text-end">{{ number_format((int) ($registrationValues[$index] ?? 0)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </div>
@endif

@if ($hasThresholdChart)
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-bullseye me-1" aria-hidden="true"></i> Observed percentage rates against configured thresholds</div>
        <div class="card-body">
            <canvas
                id="monitoringThresholdChart"
                role="img"
                aria-label="Observed percentage indicator values compared with configured thresholds for {{ $evaluation['school']->name }} ({{ $evaluation['period_label'] }})"
                aria-describedby="monitoringThresholdData"
            ></canvas>
            <details class="mt-3">
                <summary class="small text-muted">View chart data</summary>
                <div class="table-responsive mt-2">
                    <table id="monitoringThresholdData" class="table table-sm table-hover mb-0">
                        <caption class="visually-hidden">Observed percentage rates and configured thresholds for {{ $evaluation['school']->name }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">Indicator</th>
                                <th scope="col" class="text-end">Observed rate</th>
                                <th scope="col" class="text-end">Configured threshold</th>
                                <th scope="col">Direction</th>
                                <th scope="col">Status</th>
                                <th scope="col">Data quality</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($thresholdIndicators as $indicator)
                                <tr>
                                    <th scope="row">{{ $indicator['name'] }}</th>
                                    <td class="text-end">{{ number_format((float) $indicator['value'], 1) }}%</td>
                                    <td class="text-end">{{ number_format((float) $indicator['performance_threshold'], 1) }}%</td>
                                    <td>{{ $indicator['threshold_direction'] === 'at_most' ? 'At most' : 'At least' }}</td>
                                    <td>{{ $indicator['threshold_status_label'] }}</td>
                                    <td>{{ ucfirst($indicator['data_quality']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </div>
@endif

@if ($hasMonitoringCharts)
    @push('scripts')
        <script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
        <script nonce="@cspNonce">
            @if ($hasRegistrationChart)
            new Chart(document.getElementById('monitoringRegistrationChart'), {
                type: 'line',
                data: {
                    labels: @json($registrationLabels),
                    datasets: [
                        {
                            label: 'Registrations',
                            data: @json($registrationValues),
                            borderColor: '#2f6fed',
                            backgroundColor: 'rgba(47,111,237,.12)',
                            fill: false,
                            tension: .3
                        }
                    ]
                },
                options: { scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
            });
            @endif
            @if ($hasThresholdChart)
            new Chart(document.getElementById('monitoringThresholdChart'), {
                type: 'bar',
                data: {
                    labels: @json($thresholdIndicators->pluck('name')),
                    datasets: [
                        { label: 'Observed rate %', data: @json($thresholdIndicators->pluck('value')), backgroundColor: 'rgba(47,111,237,.7)' },
                        { label: 'Configured threshold %', data: @json($thresholdIndicators->pluck('performance_threshold')), backgroundColor: 'rgba(255,193,7,.75)' }
                    ]
                },
                options: { scales: { y: { beginAtZero: true, max: 100 } } }
            });
            @endif
        </script>
    @endpush
@endif
