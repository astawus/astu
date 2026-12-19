@extends('layouts.app')

@section('title', $school->name)
@section('header', $school->name)
@section('subtitle', 'School code ' . $school->code . ' · ' . ucfirst($school->status))

@section('actions')
    <a href="{{ route('platform.schools.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i> All schools</a>
    @can('platform.schools.manage')
        <a href="{{ route('platform.schools.edit', $school) }}" class="btn btn-outline-primary"><i class="bi bi-pencil me-1" aria-hidden="true"></i> Edit</a>
        <a href="{{ route('platform.context', $school) }}" class="btn btn-primary"><i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i> Enter school workspace</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    @foreach ([['Active enrollments', $stats['enrollments'], 'bi-person-check', 'blue'], ['Students', $stats['students'], 'bi-people', 'green'], ['Teachers', $stats['teachers'], 'bi-person-video3', 'purple'], ['Staff', $stats['staff'], 'bi-person-badge', 'amber'], ['User accounts', $stats['admins'], 'bi-person-gear', 'blue']] as [$label, $value, $icon, $color])
        <div class="col-6 col-xl">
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

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-building me-1" aria-hidden="true"></i> School information</div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 text-muted">Registration number</dt><dd class="col-sm-8">{{ $school->registration_number ?: '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Type</dt><dd class="col-sm-8">{{ ucfirst($school->type) }}</dd>
                    <dt class="col-sm-4 text-muted">Established</dt><dd class="col-sm-8">{{ $school->established_year ?: '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Region / Zone / Woreda</dt><dd class="col-sm-8">{{ collect([$school->region, $school->zone, $school->woreda])->filter()->implode(' / ') ?: '—' }}</dd>
                    <dt class="col-sm-4 text-muted">City / Address</dt><dd class="col-sm-8">{{ collect([$school->city, $school->address])->filter()->implode(', ') ?: '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Telephone</dt><dd class="col-sm-8">{{ $school->telephone ?: '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Official email</dt><dd class="col-sm-8">{{ $school->official_email ?: '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Website</dt><dd class="col-sm-8">{{ $school->website ?: '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Principal</dt><dd class="col-sm-8">{{ $school->principal_name ?: '—' }}</dd>
                </dl>
                @if ($school->description)
                    <hr>
                    <p class="mb-0 small text-muted">{{ $school->description }}</p>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-shield-check me-1" aria-hidden="true"></i> School status</div>
            <div class="card-body">
                <p class="small text-muted">Suspending a school blocks its users from signing in without deleting any data. Archiving keeps all records read-only through platform administration.</p>
                @can('platform.schools.manage')
                    <div class="d-flex gap-2 flex-wrap">
                        @foreach (['active' => 'Activate', 'suspended' => 'Suspend', 'archived' => 'Archive'] as $status => $label)
                            <form method="POST" action="{{ route('platform.schools.status', $school) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ $status }}">
                                <button class="btn btn-sm {{ $school->status === $status ? 'btn-secondary disabled' : ($status === 'active' ? 'btn-success' : ($status === 'suspended' ? 'btn-warning' : 'btn-outline-danger')) }}">{{ $label }}</button>
                            </form>
                        @endforeach
                    </div>
                @endcan
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-person-badge me-1" aria-hidden="true"></i> School administrators</div>
            <ul class="list-group list-group-flush">
                @forelse ($admins as $admin)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <div class="fw-semibold small">{{ $admin->name }}</div>
                            <div class="text-muted iems-fs-078">{{ $admin->email }} · {{ $admin->username }}</div>
                        </div>
                        <span class="badge-soft {{ $admin->status === 'active' ? 'green' : 'red' }}">{{ ucfirst($admin->status) }}</span>
                    </li>
                @empty
                    <li class="list-group-item text-muted small">No school administrator accounts found.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
