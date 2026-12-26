@extends('layouts.app')

@section('title', 'Platform reports')
@section('header', 'Platform reports')
@section('subtitle', 'Cross-school monitoring view for platform administrators. Attendance covers '.$from.' to '.$to.' and only aggregate totals are shown.')

@section('actions')
    <a href="{{ route('platform.reports.comparison') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i>School comparison</a>
    <a href="{{ route('platform.reports.predictions') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-cpu me-1" aria-hidden="true"></i>School predictions</a>
    <a href="{{ route('platform.reports.monitoring') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard2-pulse me-1" aria-hidden="true"></i>M&amp;E dashboard</a>
    <a href="{{ route('platform.schools.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-buildings me-1" aria-hidden="true"></i>Schools</a>
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="platformReportFrom">From</label>
                <input type="date" id="platformReportFrom" name="from" value="{{ $from }}" class="form-control form-control-sm" aria-label="From date">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="platformReportTo">To</label>
                <input type="date" id="platformReportTo" name="to" value="{{ $to }}" class="form-control form-control-sm" aria-label="To date">
            </div>
            <div class="col-md-2">
                <button class="btn btn-sm btn-primary w-100">Apply range</button>
            </div>
            <div class="col-md-4 small text-muted">
                Default range is the last 30 days. Attendance is grouped by school register session date.
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-buildings" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['active'] }}/{{ $totals['schools'] }}</div><div class="stat-label">Active schools</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['students']) }}</div><div class="stat-label">Active students</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-person-badge" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['teachers']) }}</div><div class="stat-label">Active teachers</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon {{ $totals['sms_failed'] > 0 ? 'red' : 'amber' }}"><i class="bi bi-chat-left-text" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['sms_queued']) }}</div><div class="stat-label">SMS awaiting delivery</div></div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-muted">Attendance records ({{ $from }} to {{ $to }})</div><div class="fs-4 fw-bold">{{ number_format($totals['attendance_records']) }}</div></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-muted">Combined attendance rate (present + late)</div><div class="fs-4 fw-bold text-success">{{ $totals['attendance_rate'] !== null ? $totals['attendance_rate'].'%' : '—' }}</div></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-muted">Students meeting school follow-up rate thresholds</div><div class="fs-4 fw-bold text-danger">{{ number_format($totals['students_flagged']) }}</div></div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-muted">Total billed (all time)</div><div class="fs-4 fw-bold">{{ number_format($totals['billed'], 2) }} ETB</div></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-muted">Verified collections</div><div class="fs-4 fw-bold text-success">{{ number_format($totals['collected'], 2) }} ETB</div></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-muted">Outstanding balance</div><div class="fs-4 fw-bold text-danger">{{ number_format($totals['outstanding'], 2) }} ETB</div></div></div></div>
</div>

@if ($totals['sms_failed'] > 0)
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ number_format($totals['sms_failed']) }} SMS message(s) have failed permanently across schools. Review each school's SMS log for provider errors.</div>
@endif

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-table me-1" aria-hidden="true"></i> School summary</span>
        <span class="badge-soft blue">{{ $rows->count() }} school(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <caption class="visually-hidden">Cross-school attendance, finance and SMS comparison</caption>
            <thead>
                <tr>
                    <th scope="col">School</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Students</th>
                    <th scope="col" class="text-end">Teachers</th>
                    <th scope="col" class="text-end">Attendance records</th>
                    <th scope="col" class="text-end">Attendance rate</th>
                    <th scope="col" class="text-end">Absence rate</th>
                    <th scope="col" class="text-end">Follow-up students</th>
                    <th scope="col" class="text-end">Billed</th>
                    <th scope="col" class="text-end">Collected</th>
                    <th scope="col" class="text-end">Outstanding</th>
                    <th scope="col" class="text-end">SMS queued</th>
                    <th scope="col" class="text-end">SMS failed</th>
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
                        <td class="text-end">{{ number_format($row['students']) }}</td>
                        <td class="text-end">{{ number_format($row['teachers']) }}</td>
                        <td class="text-end">{{ number_format($row['attendance_records']) }}</td>
                        <td class="text-end">{{ $row['attendance_rate'] !== null ? $row['attendance_rate'].'%' : '—' }}</td>
                        <td class="text-end">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '—' }}</td>
                        <td class="text-end {{ $row['students_flagged'] > 0 ? 'text-danger' : '' }}">{{ number_format($row['students_flagged']) }}</td>
                        <td class="text-end">{{ number_format($row['billed'], 2) }}</td>
                        <td class="text-end text-success">{{ number_format($row['collected'], 2) }}</td>
                        <td class="text-end {{ $row['outstanding'] > 0 ? 'text-danger' : '' }}">{{ number_format($row['outstanding'], 2) }}</td>
                        <td class="text-end">{{ number_format($row['sms_queued']) }}</td>
                        <td class="text-end {{ $row['sms_failed'] > 0 ? 'text-danger' : '' }}">{{ number_format($row['sms_failed']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="13"><div class="empty-state"><i class="bi bi-buildings" aria-hidden="true"></i>No schools registered yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="alert alert-light border small mt-3">
    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Platform totals aggregate data recorded by each school. They are not a substitute for school-level statutory reporting. Follow-up students are counted using each school's configured attendance and absence rate thresholds over the selected range; consecutive-day streak rules are evaluated in each school's attendance report. SMS figures count outbox rows, not confirmed handset delivery — delivery webhooks are not implemented.
</div>
@endsection
