@extends('layouts.app')

@section('title', 'My attendance')
@section('header', 'My attendance')
@section('subtitle', $student->fullName().' · '.($student->activeEnrollment?->gradeLevel?->name ?? '').' '.($student->activeEnrollment?->section?->name ?? ''))

@section('actions')
    <a href="{{ route('portal.student.results') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1"></i>My results</a>
    <a href="{{ route('portal.student.courses') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-collection-play me-1"></i>My courses</a>
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-calendar-check"></i></div><div><div class="stat-value">{{ $totals->sum() }}</div><div class="stat-label">Attendance records</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle"></i></div><div><div class="stat-value">{{ (int) ($totals['present'] ?? 0) }}</div><div class="stat-label">Present</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-clock-history"></i></div><div><div class="stat-value">{{ (int) ($totals['late'] ?? 0) }}</div><div class="stat-label">Late</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon {{ ($percentage ?? 0) >= 75 ? 'green' : 'red' }}"><i class="bi bi-percent"></i></div><div><div class="stat-value">{{ $percentage !== null ? $percentage.'%' : '—' }}</div><div class="stat-label">Attendance rate</div></div></div></div>
</div>

@if ($percentage !== null && $percentage < 75)
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i>Your attendance rate is below 75%. Contact your class teacher or guardian if there are absences that should be corrected.</div>
@endif

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-calendar3 me-1"></i> Attendance history</span>
        <span class="badge-soft blue">{{ $records->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Date</th><th>Class</th><th>Subject</th><th>Session</th><th>Status</th><th>Remarks</th></tr></thead>
            <tbody>
                @forelse ($records as $record)
                    <tr>
                        <td class="small">{{ $record->session?->date?->format('d M Y') ?? '—' }}</td>
                        <td class="small">{{ $record->session?->section?->gradeLevel?->name }} {{ $record->session?->section?->name }}</td>
                        <td class="small">{{ $record->session?->subject?->name ?? 'General' }}</td>
                        <td class="small">{{ $record->session?->session_label ?? '—' }}</td>
                        <td><span class="badge-soft {{ $record->status === 'present' ? 'green' : ($record->status === 'late' ? 'amber' : 'red') }}">{{ ucfirst($record->status) }}</span></td>
                        <td class="small text-muted">{{ $record->remarks ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-calendar-x"></i>No attendance has been recorded yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($records->hasPages())
        <div class="card-body py-2">{{ $records->links() }}</div>
    @endif
</div>
@endsection
