@extends('layouts.app')

@section('title', 'Attendance registers')
@section('header', 'Attendance registers')
@section('subtitle', $canViewAll ? 'All attendance sessions recorded in this school.' : 'Attendance sessions you recorded.')

@section('actions')
    @can('attendance.mark')
        <a href="{{ route('attendance.mark') }}" class="btn btn-sm btn-primary"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Mark attendance</a>
    @endcan
    @can('attendance.reports')
        <a href="{{ route('attendance.reports') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart me-1" aria-hidden="true"></i>Reports</a>
    @endcan
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label">From</label>
                <input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm" aria-label="From">
            </div>
            <div class="col-md-2">
                <label class="form-label">To</label>
                <input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm" aria-label="To">
            </div>
            <div class="col-md-3">
                <label class="form-label">Grade</label>
                <select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade">
                    <option value="">All grades</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}" @selected(request('grade_level_id') == $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Section</label>
                <select name="section_id" class="form-select form-select-sm" aria-label="Section">
                    <option value="">All sections</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected(request('section_id') == $section->id)>{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-sm btn-primary flex-grow-1">Filter</button>
                <a href="{{ route('attendance.sessions') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-journal-check me-1" aria-hidden="true"></i> Registers</span>
        <span class="badge-soft blue">{{ $sessions->total() }} session(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr><th scope="col">Date</th><th scope="col">Class</th><th scope="col">Subject</th><th scope="col">Teacher</th><th scope="col" class="text-end">Present</th><th scope="col" class="text-end">Absent</th><th scope="col">Status</th><th scope="col" class="text-end"></th></tr>
            </thead>
            <tbody>
                @forelse ($sessions as $session)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $session->date?->format('d M Y') }}</div>
                            <small class="text-muted">{{ $session->session_label ?: 'Daily' }}</small>
                        </td>
                        <td>{{ $session->gradeLevel?->name }} {{ $session->section?->name }}</td>
                        <td>{{ $session->subject?->name ?? 'General' }}</td>
                        <td class="small">{{ $session->teacher?->fullName() ?? '—' }}</td>
                        <td class="text-end"><span class="badge-soft green">{{ $session->present_count }}</span></td>
                        <td class="text-end"><span class="badge-soft {{ $session->absent_count > 0 ? 'red' : 'gray' }}">{{ $session->absent_count }}</span></td>
                        <td>
                            @if ($session->locked_at)
                                <span class="badge-soft gray"><i class="bi bi-lock me-1" aria-hidden="true"></i>Locked</span>
                            @else
                                <span class="badge-soft green">Open</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <a href="{{ route('attendance.sessions.show', $session) }}" class="btn btn-sm btn-outline-primary">Open</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty-state"><i class="bi bi-journal-x" aria-hidden="true"></i>No attendance registers found for this filter.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($sessions->hasPages())
        <div class="card-body py-2">{{ $sessions->links() }}</div>
    @endif
</div>
@endsection
