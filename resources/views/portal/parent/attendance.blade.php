@extends('layouts.app')

@section('title', 'Attendance · '.$student->fullName())
@section('header', $student->fullName().' — attendance')
@section('subtitle', ($student->activeEnrollment?->gradeLevel?->name ?? '').' '.($student->activeEnrollment?->section?->name ?? '').' · SMS alerts are sent to verified guardians when a student is marked absent.')

@section('actions')
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('portal.parent.results', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Results</a>
@endsection

@section('content')
@if (! $guardian->isVerified())
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Your phone number is not verified, so SMS absence alerts cannot be sent. Ask the school registrar to verify your phone number.</div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-calendar-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals->sum() }}</div><div class="stat-label">Records</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ (int) ($totals['present'] ?? 0) }}</div><div class="stat-label">Present</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-clock-history" aria-hidden="true"></i></div><div><div class="stat-value">{{ (int) ($totals['late'] ?? 0) }}</div><div class="stat-label">Late</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon {{ ($percentage ?? 0) >= 75 ? 'green' : 'red' }}"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $percentage !== null ? $percentage.'%' : '—' }}</div><div class="stat-label">Attendance rate</div></div></div></div>
</div>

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
                        <td class="small">{{ $record->session?->date?->format('d M Y') ?? '—' }}</td>
                        <td class="small">{{ $record->session?->section?->gradeLevel?->name }} {{ $record->session?->section?->name }}<div class="text-muted">{{ $record->session?->subject?->name ?? 'General' }}</div></td>
                        <td class="small">{{ $record->session?->session_label ?? '—' }}</td>
                        <td><span class="badge-soft {{ $record->status === 'present' ? 'green' : ($record->status === 'late' ? 'amber' : 'red') }}">{{ ucfirst($record->status) }}</span></td>
                        <td class="small text-muted">{{ $record->remarks ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty-state"><i class="bi bi-calendar-x" aria-hidden="true"></i>No attendance has been recorded yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($records->hasPages())
        <div class="card-body py-2">{{ $records->links() }}</div>
    @endif
</div>
@endsection
