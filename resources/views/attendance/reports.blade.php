@extends('layouts.app')

@section('title', 'Attendance reports')
@section('header', 'Attendance reports')
@section('subtitle', $periodLabel.' · Attendance rates calculated from recorded registers between '.\Illuminate\Support\Carbon::parse($from)->format('d M Y').' and '.\Illuminate\Support\Carbon::parse($to)->format('d M Y').'.')

@section('actions')
    @can('attendance.view')
        <a href="{{ route('attendance.sessions') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-journal-check me-1" aria-hidden="true"></i>Registers</a>
    @endcan
    @can('attendance.mark')
        <a href="{{ route('attendance.mark') }}" class="btn btn-sm btn-primary"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Mark attendance</a>
    @endcan
    <a href="{{ route('attendance.reports.export', array_merge(array_filter($filters, fn ($value) => filled($value)), ['format' => 'csv'])) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1" aria-hidden="true"></i>Export CSV</a>
    <a href="{{ route('attendance.reports.export', array_merge(array_filter($filters, fn ($value) => filled($value)), ['format' => 'pdf'])) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Export PDF</a>
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label" for="reportPeriod">Period</label>
                <select id="reportPeriod" name="period" class="form-select form-select-sm" aria-label="Report period">
                    @foreach ($periods as $value => $label)
                        <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="reportDate">Anchor date</label>
                <input type="date" id="reportDate" name="date" value="{{ $filters['date'] ?? $anchor }}" class="form-control form-control-sm" aria-label="Anchor date">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="reportMonth">Month</label>
                <input type="month" id="reportMonth" name="month" value="{{ $filters['month'] ?? '' }}" class="form-control form-control-sm" aria-label="Month">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="reportFrom">From</label>
                <input type="date" id="reportFrom" name="from" value="{{ $from }}" class="form-control form-control-sm" aria-label="From">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="reportTo">To</label>
                <input type="date" id="reportTo" name="to" value="{{ $to }}" class="form-control form-control-sm" aria-label="To">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="reportYear">Academic year</label>
                <select id="reportYear" name="academic_year_id" class="form-select form-select-sm" aria-label="Academic year">
                    <option value="">Current / default</option>
                    @foreach ($academicYears as $yearItem)
                        <option value="{{ $yearItem->id }}" @selected(($filters['academic_year_id'] ?? '') == $yearItem->id)>{{ $yearItem->name }}{{ $yearItem->is_current ? ' (current)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="reportTerm">Academic term</label>
                <select id="reportTerm" name="academic_term_id" class="form-select form-select-sm" aria-label="Academic term">
                    <option value="">Default term</option>
                    @foreach ($academicTerms as $termItem)
                        <option value="{{ $termItem->id }}" @selected(($filters['academic_term_id'] ?? '') == $termItem->id)>{{ $termItem->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="reportGrade">Grade</label>
                <select id="reportGrade" name="grade_level_id" class="form-select form-select-sm" aria-label="Grade">
                    <option value="">All grades</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}" @selected(($filters['grade_level_id'] ?? '') == $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="reportSection">Section</label>
                <select id="reportSection" name="section_id" class="form-select form-select-sm" aria-label="Section">
                    <option value="">All sections</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected(($filters['section_id'] ?? '') == $section->id)>{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="reportSubject">Subject</label>
                <select id="reportSubject" name="subject_id" class="form-select form-select-sm" aria-label="Subject">
                    <option value="">All subjects</option>
                    @foreach ($subjects as $subject)
                        <option value="{{ $subject->id }}" @selected(($filters['subject_id'] ?? '') == $subject->id)>{{ $subject->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="reportStudent">Student</label>
                <select id="reportStudent" name="student_id" class="form-select form-select-sm" aria-label="Student">
                    <option value="">All students</option>
                    @foreach ($students as $student)
                        <option value="{{ $student->id }}" @selected(($filters['student_id'] ?? '') == $student->id)>{{ $student->fullName() }} ({{ $student->student_number }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-sm btn-primary flex-grow-1">Apply filter</button>
                <a href="{{ route('attendance.reports') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
        <div class="form-text mt-2">Default range is month-to-date. Choose the Custom range period together with From/To to report an exact date range. Daily, weekly, monthly, term and annual periods use the anchor date, month, or selected academic year/term.</div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['present'] }}</div><div class="stat-label">Present</div></div></div></div>
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-person-x" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['absent'] }}</div><div class="stat-label">Absent</div></div></div></div>
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-clock" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['late'] }}</div><div class="stat-label">Late</div></div></div></div>
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-calendar-week" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['excused'] }}</div><div class="stat-label">Excused</div></div></div></div>
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['rate'] !== null ? $summary['rate'].'%' : '—' }}</div><div class="stat-label">Attendance rate (present + late)</div></div></div></div>
    <div class="col-sm-6 col-xl-2"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-exclamation-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['absence_rate'] !== null ? $summary['absence_rate'].'%' : '—' }}</div><div class="stat-label">Absence rate</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i> Students requiring follow-up</span>
        <span class="badge-soft {{ $followups->isEmpty() ? 'green' : 'red' }}">{{ $followups->count() }} student(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <caption class="visually-hidden">Students requiring attendance follow-up</caption>
            <thead>
                <tr>
                    <th scope="col">Student</th>
                    <th scope="col" class="text-end">Attendance rate</th>
                    <th scope="col" class="text-end">Absence rate</th>
                    <th scope="col" class="text-end">Longest absence streak</th>
                    <th scope="col">Reasons</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($followups as $row)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $row['student']->fullName() }}</div>
                            <small class="text-muted">{{ $row['student']->student_number }}</small>
                        </td>
                        <td class="text-end">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>
                        <td class="text-end">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '—' }}</td>
                        <td class="text-end">{{ $row['consecutive_absences'] }}</td>
                        <td class="small">
                            @foreach ($row['followup_reasons'] as $reason)
                                <span class="badge-soft red d-inline-block mb-1">{{ $reason }}</span>
                            @endforeach
                            @can('analytics.view')
                                <a href="{{ route('analytics.students.show', $row['student']) }}" class="d-block small">Open student monitoring</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty-state"><i class="bi bi-shield-check" aria-hidden="true"></i>No students meet the configured attendance follow-up thresholds for this period.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body border-top small text-muted">
        Follow-up thresholds: attendance below {{ rtrim(rtrim(number_format((float) $thresholds['min_rate'], 1, '.', ''), '0'), '.') }}%, absence above {{ rtrim(rtrim(number_format((float) $thresholds['absence_rate'], 1, '.', ''), '0'), '.') }}%, or {{ (int) $thresholds['consecutive_absences'] }} consecutive absence day(s). Configure these in school settings. Total records in period: {{ $summary['total'] }}.
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><i class="bi bi-people me-1" aria-hidden="true"></i> Per-student attendance (lowest first)</div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <caption class="visually-hidden">Per-student attendance</caption>
                    <thead><tr><th scope="col">Student</th><th scope="col" class="text-end">Present</th><th scope="col" class="text-end">Late</th><th scope="col" class="text-end">Absent</th><th scope="col" class="text-end">Excused</th><th scope="col" class="text-end">Rate</th><th scope="col">Follow-up</th></tr></thead>
                    <tbody>
                        @forelse ($byStudent as $row)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $row['student']->fullName() }}</div>
                                    <small class="text-muted">{{ $row['student']->student_number }}</small>
                                </td>
                                <td class="text-end">{{ $row['present'] }}</td>
                                <td class="text-end">{{ $row['late'] }}</td>
                                <td class="text-end">{{ $row['absent'] }}</td>
                                <td class="text-end">{{ $row['excused'] }}</td>
                                <td class="text-end">
                                    <span class="badge-soft {{ ($row['rate'] ?? 0) >= 85 ? 'green' : (($row['rate'] ?? 0) >= 75 ? 'amber' : 'red') }}">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</span>
                                </td>
                                <td>
                                    @if ($row['requires_followup'])
                                        <span class="badge-soft red">Follow-up</span>
                                        <div class="small text-muted">{{ implode('; ', $row['followup_reasons']) }}</div>
                                    @else
                                        <span class="badge-soft green">OK</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><div class="empty-state"><i class="bi bi-bar-chart" aria-hidden="true"></i>No attendance records in this period.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-graph-up me-1" aria-hidden="true"></i> Daily attendance rate</div>
            <div class="card-body">
                @if ($byDate->isEmpty())
                    <p class="text-muted small mb-0">No data to chart yet.</p>
                @else
                    <canvas id="attendanceChart" height="190" role="img" aria-label="Daily attendance rate chart from {{ \Illuminate\Support\Carbon::parse($from)->format('d M Y') }} to {{ \Illuminate\Support\Carbon::parse($to)->format('d M Y') }}; daily breakdown data follows." aria-describedby="dailyBreakdown"></canvas>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i> Daily breakdown</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0" id="dailyBreakdown">
                    <caption class="visually-hidden">Daily attendance rate breakdown</caption>
                    <thead><tr><th scope="col">Date</th><th scope="col" class="text-end">Rate</th></tr></thead>
                    <tbody>
                        @forelse ($byDate as $day => $rate)
                            <tr><td>{{ \Illuminate\Support\Carbon::parse($day)->format('d M Y') }}</td><td class="text-end">{{ $rate }}%</td></tr>
                        @empty
                            <tr><td colspan="2" class="text-muted small">No records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@if (count($trend['rows']) > 0)
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-activity me-1" aria-hidden="true"></i> Period trend ({{ $periodLabel }})</div>
        <div class="card-body">
            <canvas id="attendanceTrendChart" height="180" role="img" aria-label="Attendance rate trend chart for {{ $periodLabel }} from {{ \Illuminate\Support\Carbon::parse($from)->format('d M Y') }} to {{ \Illuminate\Support\Carbon::parse($to)->format('d M Y') }}; trend breakdown data follows." aria-describedby="trendBreakdown"></canvas>
            <details class="small mt-3">
                <summary>View chart data</summary>
                <div class="table-responsive">
                    <table class="table table-sm mb-0" id="trendBreakdown">
                        <caption>Attendance rate trend breakdown</caption>
                        <thead><tr><th scope="col">Period</th><th scope="col" class="text-end">Records</th><th scope="col" class="text-end">Attendance rate</th><th scope="col" class="text-end">Absence rate</th></tr></thead>
                        <tbody>
                            @foreach ($trend['rows'] as $row)
                                <tr>
                                    <td>{{ $row['label'] }}</td>
                                    <td class="text-end">{{ $row['total'] }}</td>
                                    <td class="text-end">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>
                                    <td class="text-end">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-journal-bookmark me-1" aria-hidden="true"></i> Absenteeism by subject</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <caption class="visually-hidden">Absenteeism by subject</caption>
                    <thead><tr><th scope="col">Subject</th><th scope="col" class="text-end">Records</th><th scope="col" class="text-end">Absent</th><th scope="col" class="text-end">Attendance rate</th><th scope="col" class="text-end">Absence rate</th></tr></thead>
                    <tbody>
                        @forelse ($bySubject as $row)
                            <tr>
                                <td>{{ $row['subject'] }}</td>
                                <td class="text-end">{{ $row['total'] }}</td>
                                <td class="text-end">{{ $row['absent'] }}</td>
                                <td class="text-end">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>
                                <td class="text-end">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted small">No subject attendance records in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Absenteeism by section</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <caption class="visually-hidden">Absenteeism by section</caption>
                    <thead><tr><th scope="col">Grade</th><th scope="col">Section</th><th scope="col" class="text-end">Records</th><th scope="col" class="text-end">Absent</th><th scope="col" class="text-end">Attendance rate</th><th scope="col" class="text-end">Absence rate</th></tr></thead>
                    <tbody>
                        @forelse ($bySection as $row)
                            <tr>
                                <td>{{ $row['grade'] }}</td>
                                <td>{{ $row['section'] }}</td>
                                <td class="text-end">{{ $row['total'] }}</td>
                                <td class="text-end">{{ $row['absent'] }}</td>
                                <td class="text-end">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>
                                <td class="text-end">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted small">No section attendance records in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card mt-4">
    <div class="card-header"><i class="bi bi-layers me-1" aria-hidden="true"></i> Absenteeism by grade</div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <caption class="visually-hidden">Absenteeism by grade</caption>
            <thead><tr><th scope="col">Grade</th><th scope="col" class="text-end">Records</th><th scope="col" class="text-end">Present</th><th scope="col" class="text-end">Late</th><th scope="col" class="text-end">Absent</th><th scope="col" class="text-end">Excused</th><th scope="col" class="text-end">Attendance rate</th><th scope="col" class="text-end">Absence rate</th></tr></thead>
            <tbody>
                @forelse ($byGrade as $row)
                    <tr>
                        <td>{{ $row['grade'] }}</td>
                        <td class="text-end">{{ $row['total'] }}</td>
                        <td class="text-end">{{ $row['present'] }}</td>
                        <td class="text-end">{{ $row['late'] }}</td>
                        <td class="text-end">{{ $row['absent'] }}</td>
                        <td class="text-end">{{ $row['excused'] }}</td>
                        <td class="text-end">{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>
                        <td class="text-end">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted small">No grade attendance records in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
@if ($byDate->isNotEmpty())
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script nonce="@cspNonce">
    new Chart(document.getElementById('attendanceChart'), {
        type: 'line',
        data: {
            labels: @json($byDate->keys()->map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d M'))),
            datasets: [{
                label: 'Attendance rate %',
                data: @json($byDate->values()),
                borderColor: '#2f6fed',
                backgroundColor: 'rgba(47,111,237,.12)',
                fill: true,
                tension: .3
            }]
        },
        options: { scales: { y: { beginAtZero: true, max: 100 } }, plugins: { legend: { display: false } } }
    });
    new Chart(document.getElementById('attendanceTrendChart'), {
        type: 'line',
        data: {
            labels: @json($trend['labels']),
            datasets: [
                {
                    label: 'Attendance rate %',
                    data: @json($trend['rates']),
                    borderColor: '#2f6fed',
                    backgroundColor: 'rgba(47,111,237,.12)',
                    fill: false,
                    tension: .3,
                    spanGaps: true
                },
                {
                    label: 'Absence rate %',
                    data: @json($trend['absence_rates']),
                    borderColor: '#dc3545',
                    backgroundColor: 'rgba(220,53,69,.12)',
                    fill: false,
                    tension: .3,
                    spanGaps: true
                }
            ]
        },
        options: { scales: { y: { beginAtZero: true, max: 100 } } }
    });
</script>
@endif
@endpush
