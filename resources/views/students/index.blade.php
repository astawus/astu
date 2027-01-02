@extends('layouts.app')

@section('title', 'Students')
@section('header', 'Students')
@section('subtitle', 'Admissions, enrolment, guardians and student records.')

@section('actions')
    @can('students.create')
        <a href="{{ route('students.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Admit student</a>
    @endcan
    <a href="{{ route('students.roster') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-list-columns-reverse me-1" aria-hidden="true"></i>Master roster</a>
    @can('students.merge')
        <a href="{{ route('students.duplicates') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-intersect me-1" aria-hidden="true"></i>Duplicate review</a>
    @endcan
    @can('students.export')
        <a href="{{ route('students.export', request()->query()) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1" aria-hidden="true"></i>Export CSV</a>
    @endcan
    @can('students.import')
        <a href="{{ route('students.import.form') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-upload me-1" aria-hidden="true"></i>Import CSV/Excel</a>
    @endcan
    @can('guardians.view')
        <a href="{{ route('guardians.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-telephone me-1" aria-hidden="true"></i>Guardian directory</a>
    @endcan
    @can('guardians.manage')
        <a href="{{ route('students.guardians.import.form') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person-lines-fill me-1" aria-hidden="true"></i>Import guardians</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon blue"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['active']) }}</div><div class="stat-label">Active students</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon green"><i class="bi bi-gender-male" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['male']) }}</div><div class="stat-label">Male</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon purple"><i class="bi bi-gender-female" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['female']) }}</div><div class="stat-label">Female</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon red"><i class="bi bi-telephone-x" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['without_verified_guardian']) }}</div><div class="stat-label">Without verified guardian phone</div><small class="text-muted">No absence SMS can be sent</small></div></div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Search</label>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Name or student number" aria-label="Search">
            </div>
            <div class="col-md-2">
                <label class="form-label">Grade</label>
                <select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade">
                    <option value="">All grades</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}" @selected(request('grade_level_id') == $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Section</label>
                <select name="section_id" class="form-select form-select-sm" aria-label="Section">
                    <option value="">All sections</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected(request('section_id') == $section->id)>{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">Any status</option>
                    @foreach (['active', 'transferred', 'graduated', 'archived'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label">Gender</label>
                <select name="gender" class="form-select form-select-sm" aria-label="Gender">
                    <option value="">Any</option>
                    @foreach (['male', 'female', 'other'] as $gender)
                        <option value="{{ $gender }}" @selected(request('gender') === $gender)>{{ ucfirst($gender) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-sm btn-primary flex-grow-1">Filter</button>
                <a href="{{ route('students.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-people me-1" aria-hidden="true"></i> Student register</span>
        <span class="badge-soft blue">{{ $students->total() }} result(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr><th scope="col">Student</th><th scope="col">ID</th><th scope="col">Grade / section</th><th scope="col">Guardian</th><th scope="col">Status</th><th scope="col" class="text-end">Actions</th></tr>
            </thead>
            <tbody>
                @forelse ($students as $student)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="avatar-circle">{{ strtoupper(substr($student->first_name, 0, 1)) }}</span>
                                <div>
                                    <a href="{{ route('students.show', $student) }}" class="fw-semibold text-decoration-none">{{ $student->fullName() }}</a>
                                    <div class="small text-muted">{{ ucfirst($student->gender) }}{{ $student->age() ? ' · '.$student->age().' yrs' : '' }}</div>
                                </div>
                            </div>
                        </td>
                        <td><code>{{ $student->student_number }}</code></td>
                        <td>
                            {{ $student->activeEnrollment?->gradeLevel?->name ?? '—' }}
                            <span class="text-muted">{{ $student->activeEnrollment?->section?->name }}</span>
                        </td>
                        <td>
                            @php($guardian = $student->primaryGuardian())
                            @if ($guardian)
                                <div class="small">{{ $guardian->full_name }}</div>
                                <div class="small text-muted">
                                    {{ $guardian->phone }}
                                    @if ($guardian->isVerified())
                                        <span class="badge-soft green ms-1">Verified</span>
                                    @else
                                        <span class="badge-soft amber ms-1">Unverified</span>
                                    @endif
                                </div>
                            @else
                                <span class="badge-soft red">No guardian</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge-soft {{ $student->status === 'active' ? 'green' : ($student->status === 'archived' ? 'gray' : 'amber') }}">{{ ucfirst($student->status) }}</span>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('students.show', $student) }}" class="btn btn-sm btn-outline-primary">View</a>
                            @can('students.edit')
                                <a href="{{ route('students.edit', $student) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="people">No students match this filter.</x-empty-state></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($students->hasPages())
        <div class="card-body py-2">{{ $students->links() }}</div>
    @endif
</div>
@endsection
