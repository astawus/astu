@extends('layouts.app')

@section('title', 'Staff attendance')
@section('header', 'Staff attendance')
@section('subtitle', 'Daily attendance register for active staff members.')

@section('actions')
    <a href="{{ route('staff.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Staff register</a>
    <a href="{{ route('staff.leave.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar2-check me-1" aria-hidden="true"></i>Leave requests</a>
    <a href="{{ route('staff.attendance.corrections') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Corrections</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['active'] }}</div><div class="stat-label">Active staff</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-clipboard-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['marked'] }}</div><div class="stat-label">Marked for date</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-person-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['present'] }}</div><div class="stat-label">Present or late</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-person-dash" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['absent'] }}</div><div class="stat-label">Absent</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Attendance date</label>
                <input type="date" name="date" value="{{ $date }}" class="form-control form-control-sm" aria-label="Attendance date">
            </div>
            <div class="col-md-8 d-flex gap-2">
                <button class="btn btn-sm btn-primary">View register</button>
                <a href="{{ route('staff.attendance.index') }}" class="btn btn-sm btn-outline-secondary">Today</a>
            </div>
        </form>
    </div>
</div>

@if ($lock)
    <div class="alert alert-info small">
        <i class="bi bi-lock me-1" aria-hidden="true"></i>
        This staff attendance register is locked{{ $lock->locked_at ? ' since '.$lock->locked_at->format('d M Y H:i') : '' }} by {{ $lock->lockedBy?->name ?? 'an administrator' }}.
        Direct edits are blocked; submit a correction request for an existing record and an approver will review it.
    </div>
@endif

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-calendar-week me-1" aria-hidden="true"></i> Register for {{ \Illuminate\Support\Carbon::parse($date)->format('d M Y') }}</span>
        <span class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge-soft blue">{{ $staff->count() }} active staff</span>
            @if ($lock)
                <span class="badge-soft gray"><i class="bi bi-lock me-1" aria-hidden="true"></i>Locked</span>
            @elseif ($records->isNotEmpty())
                @can('staff.attendance.lock')
                    <form method="POST" action="{{ route('staff.attendance.lock') }}" data-confirm="Lock this staff attendance register? Further changes will require an approved correction.">
                        @csrf
                        <input type="hidden" name="date" value="{{ $date }}">
                        <button class="btn btn-sm btn-outline-warning"><i class="bi bi-lock me-1" aria-hidden="true"></i>Lock register</button>
                    </form>
                @endcan
            @endif
        </span>
    </div>

    @if ($lock)
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th scope="col">Staff member</th><th scope="col">Employee no.</th><th scope="col">Department</th><th scope="col">Status</th><th scope="col">Remarks</th><th scope="col">Correction</th><th scope="col" class="text-end">Request correction</th></tr></thead>
                <tbody>
                    @forelse ($staff as $member)
                        @php($record = $records->get($member->id))
                        @php($correction = $record ? $corrections->get($record->id) : null)
                        <tr>
                            <td><div class="fw-semibold">{{ $member->fullName() }}</div><small class="text-muted">{{ $member->position }}</small></td>
                            <td><code>{{ $member->employee_no }}</code></td>
                            <td class="small">{{ $member->department ?? '-' }}</td>
                            <td>
                                @if ($record)
                                    <span class="badge-soft {{ $record->status === 'present' ? 'green' : ($record->status === 'absent' ? 'red' : 'amber') }}">{{ $statuses[$record->status] ?? ucfirst($record->status) }}</span>
                                @else
                                    <span class="badge-soft gray">Not marked</span>
                                @endif
                            </td>
                            <td class="small text-muted">{{ $record?->remarks ?? '-' }}</td>
                            <td class="small">
                                @if ($correction)
                                    <span class="badge-soft {{ ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$correction->status] ?? 'gray' }}">{{ ucfirst($correction->status) }}</span>
                                    <div class="text-muted">{{ $statuses[$correction->old_status] ?? ucfirst($correction->old_status) }} &rarr; {{ $statuses[$correction->new_status] ?? ucfirst($correction->new_status) }}</div>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="text-end">
                                @if ($record && $correction?->status !== 'pending')
                                    @can('staff.attendance.correct')
                                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#correct-staff-{{ $record->id }}">Correct</button>
                                        <div class="modal fade text-start" id="correct-staff-{{ $record->id }}" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog">
                                                <form method="POST" action="{{ route('staff.attendance.corrections.store', $record) }}" class="modal-content">
                                                    @csrf
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Request correction &middot; {{ $member->fullName() }}</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <p class="small text-muted mb-3">Current status: <strong>{{ $statuses[$record->status] ?? ucfirst($record->status) }}</strong>. Corrections are reviewed by a staff attendance approver.</p>
                                                        <div class="mb-3">
                                                            <label class="form-label">New status</label>
                                                            <select name="new_status" class="form-select" required aria-label="New status">
                                                                @foreach ($statuses as $value => $label)
                                                                    <option value="{{ $value }}" @selected($value !== $record->status)>{{ $label }}</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">New remarks</label>
                                                            <input name="new_remarks" value="{{ $record->remarks }}" class="form-control" maxlength="255" placeholder="Optional" aria-label="New remarks">
                                                        </div>
                                                        <div>
                                                            <label class="form-label">Reason *</label>
                                                            <textarea name="reason" rows="3" class="form-control" required maxlength="500" aria-label="Reason"></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                                        <button class="btn btn-sm btn-primary">Submit request</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    @endcan
                                @elseif ($record && $correction?->status === 'pending')
                                    <span class="small text-muted">Awaiting approver</span>
                                @else
                                    <span class="small text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="empty-state"><i class="bi bi-person-badge" aria-hidden="true"></i>No active staff records yet.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        @can('staff.manage')
            <form method="POST" action="{{ route('staff.attendance.store') }}">
                @csrf
                <input type="hidden" name="date" value="{{ $date }}">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th scope="col">Staff member</th><th scope="col">Employee no.</th><th scope="col">Department</th><th scope="col" class="iems-minw-170">Status</th><th scope="col" class="iems-minw-220">Remarks</th></tr></thead>
                        <tbody>
                            @forelse ($staff as $member)
                                @php($record = $records->get($member->id))
                                <tr>
                                    <td><div class="fw-semibold">{{ $member->fullName() }}</div><small class="text-muted">{{ $member->position }}</small></td>
                                    <td><code>{{ $member->employee_no }}</code></td>
                                    <td class="small">{{ $member->department ?? '-' }}</td>
                                    <td>
                                        <select name="statuses[{{ $member->id }}]" class="form-select form-select-sm" required aria-label="Attendance status for {{ $member->fullName() }}">
                                            @foreach ($statuses as $value => $label)
                                                <option value="{{ $value }}" @selected(old('statuses.'.$member->id, $record?->status ?? 'present') === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td><input name="remarks[{{ $member->id }}]" value="{{ old('remarks.'.$member->id, $record?->remarks) }}" class="form-control form-control-sm" maxlength="255" placeholder="Optional" aria-label="Remarks for {{ $member->fullName() }}"></td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><div class="empty-state"><i class="bi bi-person-badge" aria-hidden="true"></i>No active staff records yet.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($staff->isNotEmpty())
                    <div class="card-body d-flex justify-content-between align-items-center border-top">
                        <span class="small text-muted">Saving updates existing records for this date. Approved leave is auto-marked as On leave.</span>
                        <button class="btn btn-sm btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save attendance</button>
                    </div>
                @endif
            </form>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th scope="col">Staff member</th><th scope="col">Employee no.</th><th scope="col">Department</th><th scope="col">Status</th><th scope="col">Remarks</th></tr></thead>
                    <tbody>
                        @forelse ($staff as $member)
                            @php($record = $records->get($member->id))
                            <tr>
                                <td><div class="fw-semibold">{{ $member->fullName() }}</div><small class="text-muted">{{ $member->position }}</small></td>
                                <td><code>{{ $member->employee_no }}</code></td>
                                <td class="small">{{ $member->department ?? '-' }}</td>
                                <td>
                                    @if ($record)
                                        <span class="badge-soft {{ $record->status === 'present' ? 'green' : ($record->status === 'absent' ? 'red' : 'amber') }}">{{ $statuses[$record->status] ?? ucfirst($record->status) }}</span>
                                    @else
                                        <span class="badge-soft gray">Not marked</span>
                                    @endif
                                </td>
                                <td class="small text-muted">{{ $record?->remarks ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty-state"><i class="bi bi-person-badge" aria-hidden="true"></i>No active staff records yet.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endcan
    @endif
</div>
@endsection
