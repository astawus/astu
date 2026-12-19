@extends('layouts.app')

@section('title', 'Schools')
@section('header', 'Schools')
@section('subtitle', 'Register, activate and monitor participating schools.')

@section('actions')
    @can('platform.schools.manage')
        <a href="{{ route('platform.schools.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Register school</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    @foreach ([['All schools', $counts['all'], 'bi-buildings', 'blue'], ['Active', $counts['active'], 'bi-check-circle', 'green'], ['Suspended', $counts['suspended'], 'bi-pause-circle', 'amber'], ['Archived', $counts['archived'], 'bi-archive', 'gray']] as [$label, $value, $icon, $color])
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon {{ $color }}"><i class="bi {{ $icon }}" aria-hidden="true"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($value) }}</div>
                    <div class="stat-label">{{ $label }}</div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-buildings me-1" aria-hidden="true"></i> School register</span>
        <form class="d-flex gap-2" method="GET" action="{{ route('platform.schools.index') }}">
            <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search name, code, city" aria-label="Search schools">
            <select name="status" class="form-select form-select-sm w-auto" aria-label="School status">
                <option value="">Any status</option>
                @foreach (['active', 'suspended', 'archived'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
            <button class="btn btn-sm btn-outline-primary">Filter</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th scope="col">School</th>
                    <th scope="col">Code</th>
                    <th scope="col">Location</th>
                    <th scope="col" class="text-end">Students</th>
                    <th scope="col" class="text-end">Teachers</th>
                    <th scope="col">Status</th>
                    <th scope="col"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($schools as $school)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $school->name }}</div>
                            <small class="text-muted">{{ ucfirst($school->type) }} · {{ $school->official_email ?: 'No email' }}</small>
                        </td>
                        <td><span class="badge-soft blue">{{ $school->code }}</span></td>
                        <td>{{ collect([$school->city, $school->zone, $school->region])->filter()->implode(', ') ?: '—' }}</td>
                        <td class="text-end">{{ number_format($school->students_count) }}</td>
                        <td class="text-end">{{ number_format($school->teachers_count) }}</td>
                        <td>
                            <span class="badge-soft {{ $school->status === 'active' ? 'green' : ($school->status === 'suspended' ? 'amber' : 'gray') }}">
                                {{ ucfirst($school->status) }}
                            </span>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('platform.schools.show', $school) }}" class="btn btn-sm btn-outline-primary">View</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <i class="bi bi-buildings" aria-hidden="true"></i>
                                No schools found. @can('platform.schools.manage') <a href="{{ route('platform.schools.create') }}">Register the first school</a>. @endcan
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($schools->hasPages())
        <div class="card-footer bg-white">{{ $schools->links() }}</div>
    @endif
</div>
@endsection
