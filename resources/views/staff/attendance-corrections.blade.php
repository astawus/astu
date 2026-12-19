@extends('layouts.app')

@section('title', 'Staff attendance corrections')
@section('header', 'Staff attendance corrections')
@section('subtitle', 'Review requested changes to locked staff attendance registers.')

@section('actions')
    <a href="{{ route('staff.attendance.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar-week me-1" aria-hidden="true"></i>Staff attendance</a>
    <a href="{{ route('staff.leave.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar2-check me-1" aria-hidden="true"></i>Leave requests</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="card mb-4">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center">
        <span class="text-muted small me-2">Status:</span>
        @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $key => $label)
            <a href="{{ route('staff.attendance.corrections', ['status' => $key]) }}" class="btn btn-sm {{ $status === $key ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</a>
        @endforeach
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Staff attendance correction requests</span>
        <span class="badge-soft blue">{{ $corrections->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th scope="col">Staff member</th><th scope="col">Date</th><th scope="col">Change</th><th scope="col">Remarks</th><th scope="col">Reason</th><th scope="col">Requested by</th><th scope="col">Status</th><th scope="col" class="text-end">Review</th></tr>
            </thead>
            <tbody>
                @forelse ($corrections as $correction)
                    @php($record = $correction->record)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $record?->staff?->fullName() ?? '—' }}</div>
                            <small class="text-muted">{{ $record?->staff?->employee_no }}</small>
                        </td>
                        <td class="small">{{ $record?->date?->format('d M Y') ?? '—' }}</td>
                        <td>
                            <span class="badge-soft gray">{{ $statuses[$correction->old_status] ?? ucfirst($correction->old_status) }}</span>
                            <i class="bi bi-arrow-right mx-1" aria-hidden="true"></i>
                            <span class="badge-soft {{ $correction->new_status === 'absent' ? 'red' : 'green' }}">{{ $statuses[$correction->new_status] ?? ucfirst($correction->new_status) }}</span>
                        </td>
                        <td class="small iems-maxw-180">
                            <div>{{ $correction->old_remarks ?: '—' }}</div>
                            <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            <div>{{ $correction->new_remarks ?: '—' }}</div>
                        </td>
                        <td class="small iems-maxw-220">{{ $correction->reason }}</td>
                        <td class="small">
                            {{ $correction->requestedBy?->name ?? '—' }}
                            <div class="text-muted">{{ $correction->created_at?->format('d M Y H:i') }}</div>
                        </td>
                        <td>
                            <span class="badge-soft {{ ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$correction->status] ?? 'gray' }}">{{ ucfirst($correction->status) }}</span>
                            @if ($correction->reviewedBy)
                                <div class="small text-muted">{{ $correction->reviewedBy->name }} · {{ $correction->reviewed_at?->format('d M Y') }}</div>
                            @endif
                            @if ($correction->review_remarks)
                                <div class="small text-muted">{{ $correction->review_remarks }}</div>
                            @endif
                        </td>
                        <td class="text-end">
                            @if ($correction->status === 'pending')
                                @can('staff.attendance.approve')
                                    <form method="POST" action="{{ route('staff.attendance.corrections.review', $correction) }}" class="d-inline-flex flex-column gap-1 align-items-end">
                                        @csrf
                                        <input type="text" name="review_remarks" class="form-control form-control-sm" placeholder="Optional remark" maxlength="500" aria-label="Staff attendance review remarks">
                                        <div class="d-flex gap-1">
                                            <button name="decision" value="approved" class="btn btn-sm btn-outline-success">Approve</button>
                                            <button name="decision" value="rejected" class="btn btn-sm btn-outline-danger">Reject</button>
                                        </div>
                                    </form>
                                @else
                                    <span class="small text-muted">Awaiting approver</span>
                                @endcan
                            @else
                                <span class="small text-muted">Reviewed</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty-state"><i class="bi bi-pencil-square" aria-hidden="true"></i>No staff attendance correction requests for this status.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($corrections->hasPages())
        <div class="card-body py-2">{{ $corrections->links() }}</div>
    @endif
</div>
@endsection
