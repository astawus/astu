@extends('layouts.app')

@section('title', 'Guardians')
@section('header', 'Guardians & parents')
@section('subtitle', 'Guardian directory, contact details, phone verification and parent portal accounts.')

@section('actions')
    @can('guardians.manage')
        <a href="{{ route('guardians.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>New guardian</a>
        <a href="{{ route('students.guardians.import.form') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-upload me-1" aria-hidden="true"></i>Import guardians</a>
    @endcan
    @can('students.view')
        <a href="{{ route('students.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-people me-1" aria-hidden="true"></i>Students</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon blue"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['total']) }}</div><div class="stat-label">Linked guardians</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon green"><i class="bi bi-patch-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['verified']) }}</div><div class="stat-label">Phone verified</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon purple"><i class="bi bi-person-badge" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['accounts']) }}</div><div class="stat-label">Portal accounts</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon amber"><i class="bi bi-archive" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['archived_only']) }}</div><div class="stat-label">Archived / merged links only</div></div></div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('guardians.index') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="guardian-search">Search</label>
                <input type="search" id="guardian-search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Name, phone or email" aria-label="Search guardians">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="guardian-student-filter">Linked student</label>
                <select id="guardian-student-filter" name="student_id" class="form-select form-select-sm" aria-label="Linked student">
                    <option value="">Any student</option>
                    @foreach ($students as $student)
                        <option value="{{ $student->id }}" @selected((string) request('student_id') === (string) $student->id)>{{ $student->student_number }} - {{ $student->fullName() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="guardian-verification-filter">Phone status</label>
                <select id="guardian-verification-filter" name="verification" class="form-select form-select-sm" aria-label="Phone verification status">
                    <option value="">Any status</option>
                    <option value="verified" @selected(request('verification') === 'verified')>Verified</option>
                    <option value="unverified" @selected(request('verification') === 'unverified')>Unverified</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="guardian-account-filter">Portal account</label>
                <select id="guardian-account-filter" name="account" class="form-select form-select-sm" aria-label="Portal account status">
                    <option value="">Any</option>
                    <option value="linked" @selected(request('account') === 'linked')>Has account</option>
                    <option value="none" @selected(request('account') === 'none')>No account</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="guardian-channel-filter">Preferred channel</label>
                <select id="guardian-channel-filter" name="channel" class="form-select form-select-sm" aria-label="Preferred contact channel">
                    <option value="">Any channel</option>
                    @foreach (\App\Services\GuardianManagementService::PREFERRED_CHANNELS as $channel)
                        <option value="{{ $channel }}" @selected(request('channel') === $channel)>{{ ucfirst($channel) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="guardian-link-state-filter">Student links</label>
                <select id="guardian-link-state-filter" name="link_state" class="form-select form-select-sm" aria-label="Student link state">
                    <option value="">Any linked students</option>
                    <option value="current" @selected(request('link_state') === 'current')>Has current student link</option>
                    <option value="archived" @selected(request('link_state') === 'archived')>Archived / merged links only</option>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button class="btn btn-sm btn-primary flex-grow-1">Filter</button>
                <a href="{{ route('guardians.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-telephone me-1" aria-hidden="true"></i> Guardian directory</span>
        <span class="badge-soft blue">{{ $guardians->total() }} result(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Guardian</th>
                    <th scope="col">Contact</th>
                    <th scope="col">Linked students</th>
                    <th scope="col">Phone verification</th>
                    <th scope="col">Portal account</th>
                    <th scope="col" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($guardians as $guardian)
                    @php($currentLinks = $guardian->students->filter(fn ($student) => ! $student->trashed())->count())
                    <tr>
                        <td>
                            <a href="{{ route('guardians.show', $guardian) }}" class="fw-semibold text-decoration-none">{{ $guardian->full_name }}</a>
                            <div class="small text-muted">
                                {{ ucfirst($guardian->preferred_channel) }} contact
                                @if ($guardian->language)
                                    &middot; {{ $guardian->language }}
                                @endif
                            </div>
                        </td>
                        <td class="small">
                            <div>{{ $guardian->phone }}</div>
                            @if ($guardian->alt_phone)
                                <div class="text-muted">Alt: {{ $guardian->alt_phone }}</div>
                            @endif
                            @if ($guardian->email)
                                <div class="text-muted">{{ $guardian->email }}</div>
                            @endif
                        </td>
                        <td class="small">
                            @forelse ($guardian->students->take(4) as $student)
                                <div class="mb-1">
                                    <a href="{{ route('students.show', $student) }}" class="text-decoration-none">{{ $student->fullName() }}</a>
                                    @if ($student->trashed())
                                        @if ($student->merged_into_student_id !== null)
                                            <span class="badge-soft purple">Merged</span>
                                        @else
                                            <span class="badge-soft gray">Archived</span>
                                        @endif
                                    @else
                                        <span class="text-muted">{{ $student->activeEnrollment?->gradeLevel?->name }} {{ $student->activeEnrollment?->section?->name }}</span>
                                    @endif
                                </div>
                            @empty
                                <span class="text-muted">No school links</span>
                            @endforelse
                            @if ($guardian->students->count() > 4)
                                <div class="text-muted">+{{ $guardian->students->count() - 4 }} more</div>
                            @endif
                            @if ($currentLinks === 0)
                                <span class="badge-soft amber">Archived / merged links only</span>
                            @endif
                        </td>
                        <td>
                            @if ($guardian->isVerified())
                                <span class="badge-soft green">Verified</span>
                            @else
                                <span class="badge-soft amber">Unverified</span>
                            @endif
                        </td>
                        <td class="small">
                            @if ($guardian->user)
                                <span class="badge-soft green">{{ $guardian->user->username }}</span>
                                <div class="text-muted">{{ ucfirst($guardian->user->status) }}</div>
                            @else
                                <span class="badge-soft gray">No account</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="d-flex flex-wrap gap-1 justify-content-end">
                                <a href="{{ route('guardians.show', $guardian) }}" class="btn btn-sm btn-outline-primary">View</a>
                                @can('guardians.manage')
                                    <a href="{{ route('guardians.edit', $guardian) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6"><x-empty-state icon="people">No guardians match this filter.</x-empty-state></td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($guardians->hasPages())
        <div class="card-body py-2">{{ $guardians->links() }}</div>
    @endif
</div>
@endsection
