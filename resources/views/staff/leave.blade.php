@extends('layouts.app')

@section('title', 'Staff leave')
@section('header', 'Staff leave')
@section('subtitle', 'Leave requests for staff members with approval tracking.')

@section('actions')
    <a href="{{ route('staff.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Staff register</a>
    <a href="{{ route('staff.attendance.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar-week me-1" aria-hidden="true"></i>Staff attendance</a>
    @can('staff.manage')
        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#leaveModal" @disabled($staff->isEmpty())><i class="bi bi-calendar-plus me-1" aria-hidden="true"></i>Record leave</button>
    @endcan
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="alert alert-info small"><i class="bi bi-info-circle me-1" aria-hidden="true"></i> Approving a leave request automatically marks staff attendance as <strong>On leave</strong> for every date in the range. Existing attendance records for those dates are updated.</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-hourglass-split" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['pending'] }}</div><div class="stat-label">Pending</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['approved'] }}</div><div class="stat-label">Approved</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-x-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['rejected'] }}</div><div class="stat-label">Rejected</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-calendar-event" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['on_leave_today'] }}</div><div class="stat-label">On leave today</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" data-auto-submit aria-label="Status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-calendar2-check me-1" aria-hidden="true"></i> Leave records</span>
        <span class="badge-soft blue">{{ $records->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Staff member</th><th scope="col">Type</th><th scope="col">Dates</th><th scope="col">Days</th><th scope="col">Reason</th><th scope="col">Status</th><th scope="col" class="text-end">Action</th></tr></thead>
            <tbody>
                @forelse ($records as $record)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $record->staff?->fullName() ?? 'Unknown staff' }}</div>
                            <small class="text-muted">{{ $record->staff?->employee_no }}</small>
                        </td>
                        <td class="small">{{ $types[$record->type] ?? ucfirst($record->type) }}</td>
                        <td class="small">{{ $record->start_date?->format('d M Y') }} - {{ $record->end_date?->format('d M Y') }}</td>
                        <td>{{ $record->days() }}</td>
                        <td class="small text-muted iems-maxw-220">{{ \Illuminate\Support\Str::limit($record->reason ?? '-', 80) }}</td>
                        <td>
                            <span class="badge-soft {{ $record->status === 'approved' ? 'green' : ($record->status === 'rejected' ? 'red' : ($record->status === 'pending' ? 'amber' : 'gray')) }}">{{ ucfirst($record->status) }}</span>
                            @if ($record->approver)
                                <div class="small text-muted">by {{ $record->approver->name }}</div>
                            @endif
                        </td>
                        <td class="text-end">
                            @if ($record->status === 'pending')
                                @can('staff.manage')
                                    <div class="d-inline-flex gap-1">
                                        <form method="POST" action="{{ route('staff.leave.review', $record) }}" data-confirm="Approve this leave request?">
                                            @csrf
                                            <input type="hidden" name="decision" value="approved">
                                            <button class="btn btn-sm btn-outline-success">Approve</button>
                                        </form>
                                        <form method="POST" action="{{ route('staff.leave.review', $record) }}" data-confirm="Reject this leave request?">
                                            @csrf
                                            <input type="hidden" name="decision" value="rejected">
                                            <button class="btn btn-sm btn-outline-danger">Reject</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="small text-muted">Awaiting review</span>
                                @endcan
                            @else
                                <span class="small text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-calendar-x" aria-hidden="true"></i>No leave records found.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($records->hasPages())
        <div class="card-body py-2">{{ $records->links() }}</div>
    @endif
</div>

@can('staff.manage')
    <div class="modal fade" id="leaveModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('staff.leave.store') }}" class="modal-content">
                @csrf
                <div class="modal-header"><h5 class="modal-title">Record leave request</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body row g-3">
                    <div class="col-12">
                        <label class="form-label">Staff member *</label>
                        <select name="staff_id" class="form-select form-select-sm" required aria-label="Staff member">
                            <option value="">Select staff</option>
                            @foreach ($staff as $member)
                                <option value="{{ $member->id }}" @selected(old('staff_id') == $member->id)>{{ $member->fullName() }} ({{ $member->employee_no }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Leave type *</label>
                        <select name="type" class="form-select form-select-sm" required aria-label="Leave type">
                            @foreach ($types as $value => $label)
                                <option value="{{ $value }}" @selected(old('type', 'annual') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3"><label class="form-label">Start date *</label><input type="date" name="start_date" value="{{ old('start_date', today()->toDateString()) }}" class="form-control form-control-sm" required aria-label="Start date"></div>
                    <div class="col-md-3"><label class="form-label">End date *</label><input type="date" name="end_date" value="{{ old('end_date', today()->toDateString()) }}" class="form-control form-control-sm" required aria-label="End date"></div>
                    <div class="col-12"><label class="form-label">Reason</label><textarea name="reason" rows="3" class="form-control form-control-sm" maxlength="1000" aria-label="Reason">{{ old('reason') }}</textarea></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Save request</button></div>
            </form>
        </div>
    </div>
@endcan
@endsection
