@extends('layouts.app')

@section('title', 'Students')
@section('header', 'Students')
@section('subtitle', 'Admissions, enrolment, guardians and student records.')

@section('actions')
    @can('students.create')
        <a href="{{ route('students.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-person-plus me-1"></i>Admit student</a>
    @endcan
    @can('students.export')
        <a href="{{ route('students.export', request()->query()) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1"></i>Export CSV</a>
    @endcan
    @can('students.import')
        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#importModal"><i class="bi bi-upload me-1"></i>Import CSV</button>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon blue"><i class="bi bi-people"></i></div><div><div class="stat-value">{{ number_format($stats['active']) }}</div><div class="stat-label">Active students</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon green"><i class="bi bi-gender-male"></i></div><div><div class="stat-value">{{ number_format($stats['male']) }}</div><div class="stat-label">Male</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon purple"><i class="bi bi-gender-female"></i></div><div><div class="stat-value">{{ number_format($stats['female']) }}</div><div class="stat-label">Female</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon red"><i class="bi bi-telephone-x"></i></div><div><div class="stat-value">{{ number_format($stats['without_verified_guardian']) }}</div><div class="stat-label">Without verified guardian phone</div><small class="text-muted">No absence SMS can be sent</small></div></div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Search</label>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Name or student number">
            </div>
            <div class="col-md-2">
                <label class="form-label">Grade</label>
                <select name="grade_level_id" class="form-select form-select-sm">
                    <option value="">All grades</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}" @selected(request('grade_level_id') == $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Section</label>
                <select name="section_id" class="form-select form-select-sm">
                    <option value="">All sections</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected(request('section_id') == $section->id)>{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Any status</option>
                    @foreach (['active', 'transferred', 'graduated', 'archived'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label">Gender</label>
                <select name="gender" class="form-select form-select-sm">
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
        <span><i class="bi bi-people me-1"></i> Student register</span>
        <span class="badge-soft blue">{{ $students->total() }} result(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr><th>Student</th><th>ID</th><th>Grade / section</th><th>Guardian</th><th>Status</th><th class="text-end">Actions</th></tr>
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
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-people"></i>No students match this filter.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($students->hasPages())
        <div class="card-body py-2">{{ $students->links() }}</div>
    @endif
</div>

@can('students.import')
    <div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('students.import') }}" enctype="multipart/form-data" class="modal-content">
                @csrf
                <div class="modal-header"><h5 class="modal-title">Import students from CSV</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <p class="small text-muted">Required columns: <code>first_name</code>, <code>last_name</code>, <code>gender</code>, <code>grade</code>. Optional: <code>middle_name</code>, <code>date_of_birth</code>, <code>section</code>, <code>guardian_name</code>, <code>guardian_phone</code>, <code>guardian_relationship</code>.</p>
                    <div class="mb-3">
                        <label class="form-label">Academic year</label>
                        <select name="academic_year_id" class="form-select form-select-sm" required>
                            @foreach ($currentYear ? [$currentYear] : [] as $year)
                                <option value="{{ $year->id }}">{{ $year->name }}</option>
                            @endforeach
                            @foreach (\App\Models\AcademicYear::query()->where('is_current', false)->orderByDesc('start_date')->get() as $year)
                                <option value="{{ $year->id }}">{{ $year->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label">CSV file</label>
                        <input type="file" name="file" accept=".csv,text/csv" class="form-control form-control-sm" required>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Import</button></div>
            </form>
        </div>
    </div>
@endcan
@endsection
