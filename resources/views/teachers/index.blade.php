@extends('layouts.app')

@section('title', 'Teachers')
@section('header', 'Teachers')
@section('subtitle', 'Teaching staff, assignments and portal accounts.')

@section('actions')
    @can('teachers.manage')
        <a href="{{ route('teachers.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Add teacher</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-person-video3" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['total'] }}</div><div class="stat-label">Teachers</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-person-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['active'] }}</div><div class="stat-label">Active</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-diagram-3" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['unassigned'] }}</div><div class="stat-label">Without assignments</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-person-badge" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['with_accounts'] }}</div><div class="stat-label">With portal accounts</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label">Search</label><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Name, employee number, phone" aria-label="Search"></div>
            <div class="col-md-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">Any</option>
                    @foreach (['active', 'inactive', 'suspended'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between"><span><i class="bi bi-person-video3 me-1" aria-hidden="true"></i> Teaching staff</span><span class="badge-soft blue">{{ $teachers->total() }}</span></div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th scope="col">Teacher</th><th scope="col">Employee no.</th><th scope="col">Specialization</th><th scope="col">Assignments</th><th scope="col">Account</th><th scope="col">Status</th><th scope="col" class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($teachers as $teacher)
                    <tr>
                        <td>
                            <a href="{{ route('teachers.show', $teacher) }}" class="fw-semibold text-decoration-none">{{ $teacher->fullName() }}</a>
                            <div class="small text-muted">{{ $teacher->phone ?? $teacher->email }}</div>
                        </td>
                        <td><code>{{ $teacher->employee_no }}</code></td>
                        <td>{{ $teacher->specialization ?? $teacher->qualification ?? '—' }}</td>
                        <td><span class="badge-soft {{ $teacher->assignments_count > 0 ? 'blue' : 'amber' }}">{{ $teacher->assignments_count }}</span></td>
                        <td>@if ($teacher->user_id)<span class="badge-soft green">Yes</span>@else<span class="badge-soft gray">No</span>@endif</td>
                        <td><span class="badge-soft {{ $teacher->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($teacher->status) }}</span></td>
                        <td class="text-end"><a href="{{ route('teachers.show', $teacher) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-person-video3" aria-hidden="true"></i>No teachers recorded yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($teachers->hasPages())<div class="card-body py-2">{{ $teachers->links() }}</div>@endif
</div>
@endsection
