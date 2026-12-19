@extends('layouts.app')

@section('title', 'Attendance reports')
@section('header', 'Attendance reports')
@section('subtitle', 'Attendance rates calculated from recorded registers between '.\Illuminate\Support\Carbon::parse($from)->format('d M Y').' and '.\Illuminate\Support\Carbon::parse($to)->format('d M Y').'.')

@section('actions')
    @can('attendance.view')
        <a href="{{ route('attendance.sessions') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-journal-check me-1" aria-hidden="true"></i>Registers</a>
    @endcan
    @can('attendance.mark')
        <a href="{{ route('attendance.mark') }}" class="btn btn-sm btn-primary"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Mark attendance</a>
    @endcan
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label">From</label>
                <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm" aria-label="From">
            </div>
            <div class="col-md-2">
                <label class="form-label">To</label>
                <input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm" aria-label="To">
            </div>
            <div class="col-md-3">
                <label class="form-label">Grade</label>
                <select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade">
                    <option value="">All grades</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}" @selected(($filters['grade_level_id'] ?? '') == $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Section</label>
                <select name="section_id" class="form-select form-select-sm" aria-label="Section">
                    <option value="">All sections</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected(($filters['section_id'] ?? '') == $section->id)>{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Apply filter</button></div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['present'] }}</div><div class="stat-label">Present</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-person-x" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['absent'] }}</div><div class="stat-label">Absent</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-clock" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['late'] }}</div><div class="stat-label">Late</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['rate'] !== null ? $summary['rate'].'%' : '—' }}</div><div class="stat-label">Attendance rate (present + late)</div></div></div></div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><i class="bi bi-people me-1" aria-hidden="true"></i> Per-student attendance (lowest first)</div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th scope="col">Student</th><th scope="col" class="text-end">Present</th><th scope="col" class="text-end">Late</th><th scope="col" class="text-end">Absent</th><th scope="col" class="text-end">Excused</th><th scope="col" class="text-end">Rate</th></tr></thead>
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
                            </tr>
                        @empty
                            <tr><td colspan="6"><div class="empty-state"><i class="bi bi-bar-chart" aria-hidden="true"></i>No attendance records in this period.</div></td></tr>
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
</script>
@endif
@endpush
