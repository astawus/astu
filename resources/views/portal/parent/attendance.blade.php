@extends('layouts.app')

@section('title', 'Attendance · '.$student->fullName())
@section('header', $student->fullName().' — attendance')
@section('subtitle', ($student->activeEnrollment?->gradeLevel?->name ?? '').' '.($student->activeEnrollment?->section?->name ?? '').' · SMS alerts are sent to verified guardians when a student is marked absent.')

@section('actions')
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('portal.parent.results', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Results</a>
@endsection

@section('content')
@include('portal.parent._nav', ['student' => $student])

@if (! $guardian->isVerified())
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Your phone number is not verified, so SMS absence alerts cannot be sent. Ask the school registrar to verify your phone number.</div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-calendar-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals->sum() }}</div><div class="stat-label">Records</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ (int) ($totals['present'] ?? 0) }}</div><div class="stat-label">Present</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-clock-history" aria-hidden="true"></i></div><div><div class="stat-value">{{ (int) ($totals['late'] ?? 0) }}</div><div class="stat-label">Late</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon {{ ($percentage ?? 0) >= 75 ? 'green' : 'red' }}"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $percentage !== null ? $percentage.'%' : '—' }}</div><div class="stat-label">Attendance rate</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="attendance-status">Status</label>
                <select id="attendance-status" name="status" class="form-select form-select-sm" data-auto-submit aria-label="Attendance status">
                    <option value="">All statuses</option>
                    @foreach (['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="attendance-from">From date</label>
                <input id="attendance-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control form-control-sm" aria-label="From date">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="attendance-to">To date</label>
                <input id="attendance-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control form-control-sm" aria-label="To date">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                @if (($filters['status'] ?? null) || ($filters['from'] ?? null) || ($filters['to'] ?? null))
                    <a href="{{ route('portal.parent.attendance', $student) }}" class="btn btn-sm btn-outline-secondary">Clear</a>
                @endif
            </div>
        </form>
    </div>
</div>

@if (($totals['absent'] ?? 0) > 0 || ($totals['excused'] ?? 0) > 0)
    <div class="alert alert-light border small d-flex flex-wrap gap-3">
        <span><i class="bi bi-x-circle text-danger me-1" aria-hidden="true"></i>Absent: <strong>{{ (int) ($totals['absent'] ?? 0) }}</strong></span>
        <span><i class="bi bi-shield-check text-secondary me-1" aria-hidden="true"></i>Excused: <strong>{{ (int) ($totals['excused'] ?? 0) }}</strong></span>
        <a href="{{ route('portal.parent.attendance', array_filter(['student' => $student, 'status' => 'absent'])) }}">Show absence history</a>
        <a href="{{ route('portal.parent.notifications', $student) }}">SMS notification history</a>
    </div>
@endif

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-calendar3 me-1" aria-hidden="true"></i> Attendance history</span>
        <span class="badge-soft blue">{{ $records->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Date</th><th scope="col">Class / subject</th><th scope="col">Session</th><th scope="col">Status</th><th scope="col">Remarks</th></tr></thead>
            <tbody>
                @forelse ($records as $record)
                    <tr>
                        <td class="small text-nowrap">{{ $record->session?->date?->format('d M Y') ?? '—' }}</td>
                        <td class="small">{{ $record->session?->section?->gradeLevel?->name }} {{ $record->session?->section?->name }}<div class="text-muted">{{ $record->session?->subject?->name ?? 'General' }}</div></td>
                        <td class="small">{{ $record->session?->session_label ?? '—' }}</td>
                        <td><span class="badge-soft {{ ['present' => 'green', 'late' => 'amber', 'absent' => 'red', 'excused' => 'blue'][$record->status] ?? 'gray' }}">{{ ucfirst($record->status) }}</span></td>
                        <td class="small text-muted">{{ $record->remarks ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty-state"><i class="bi bi-calendar-x" aria-hidden="true"></i>{{ (($filters['status'] ?? null) || ($filters['from'] ?? null) || ($filters['to'] ?? null)) ? 'No attendance records match the selected filters.' : 'No attendance has been recorded yet.' }}</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($records->hasPages())
        <div class="card-body py-2">{{ $records->links() }}</div>
    @endif
</div>
@endsection
