@extends('layouts.app')

@section('title', 'My children')
@section('header', 'Parent portal')
@section('subtitle', 'Linked children, results, attendance and school fees.')

@section('actions')
    <a href="{{ route('messages.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Messages</a>
@endsection

@section('content')
<div class="mb-4">
    <h6 class="text-muted text-uppercase small fw-bold">Guardian</h6>
    <div class="card">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="fw-semibold">{{ $guardian->full_name }}</div>
                <div class="small text-muted">Guardian account{{ $guardian->phone ? ' · '.$guardian->phone : '' }}{{ $guardian->email ? ' · '.$guardian->email : '' }}</div>
            </div>
            <div>
                @if ($guardian->isVerified())
                    <span class="badge-soft green"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Phone verified</span>
                @else
                    <span class="badge-soft amber"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Phone not verified — SMS alerts are not sent</span>
                @endif
            </div>
        </div>
    </div>
</div>

<h6 class="text-muted text-uppercase small fw-bold mb-2">Children</h6>
<div class="row g-4">
    @forelse ($children as $child)
        <div class="col-md-6 col-xl-4">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="avatar-circle">{{ strtoupper(substr($child->first_name, 0, 1).substr($child->last_name, 0, 1)) }}</div>
                        <div>
                            <div class="fw-semibold">{{ $child->fullName() }}</div>
                            <div class="small text-muted">{{ $child->student_number }}</div>
                        </div>
                    </div>
                    <div class="small">
                        <div class="d-flex justify-content-between py-1"><span class="text-muted">School</span><span class="fw-semibold">{{ $child->school?->name ?? '—' }}</span></div>
                        <div class="d-flex justify-content-between py-1"><span class="text-muted">Class</span><span class="fw-semibold">{{ $child->activeEnrollment?->gradeLevel?->name }} {{ $child->activeEnrollment?->section?->name }}</span></div>
                        <div class="d-flex justify-content-between py-1"><span class="text-muted">Status</span><span class="badge-soft {{ $child->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($child->status) }}</span></div>
                    </div>
                </div>
                <div class="card-footer d-flex flex-wrap gap-2">
                    <a href="{{ route('portal.parent.show', $child) }}" class="btn btn-sm btn-outline-primary flex-grow-1">Overview</a>
                    <a href="{{ route('portal.parent.results', $child) }}" class="btn btn-sm btn-outline-secondary flex-grow-1">Results</a>
                    <a href="{{ route('portal.parent.attendance', $child) }}" class="btn btn-sm btn-outline-secondary flex-grow-1">Attendance</a>
                    <a href="{{ route('portal.parent.timetable', $child) }}" class="btn btn-sm btn-outline-secondary flex-grow-1">Timetable</a>
                    <a href="{{ route('portal.parent.payments', $child) }}" class="btn btn-sm btn-outline-secondary flex-grow-1">Payments</a>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12"><div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-people" aria-hidden="true"></i>No children are linked to your guardian account. Contact the school registrar.</div></div></div></div>
    @endforelse
</div>
@endsection
