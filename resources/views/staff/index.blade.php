@extends('layouts.app')

@section('title', 'Staff')
@section('header', 'Staff')
@section('subtitle', 'Non-teaching staff, departments and HR records.')

@section('actions')
    <a href="{{ route('staff.attendance.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar-week me-1" aria-hidden="true"></i>Staff attendance</a>
    <a href="{{ route('staff.leave.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar2-check me-1" aria-hidden="true"></i>Leave requests</a>
    @can('staff.manage')
        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#staffModal"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Add staff member</button>
    @endcan
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['total'] }}</div><div class="stat-label">Staff records</div></div></div></div>
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-person-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['active'] }}</div><div class="stat-label">Active</div></div></div></div>
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-diagram-3" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['departments'] }}</div><div class="stat-label">Departments</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-5"><label class="form-label">Search</label><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Name, employee number, position" aria-label="Search"></div>
            <div class="col-md-4">
                <label class="form-label">Department</label>
                <select name="department" class="form-select form-select-sm" aria-label="Department">
                    <option value="">All departments</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department }}" @selected(request('department') === $department)>{{ $department }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2"><button class="btn btn-sm btn-primary flex-grow-1">Filter</button><a href="{{ route('staff.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-person-badge me-1" aria-hidden="true"></i> Staff register</span>
        <span class="badge-soft blue">{{ $staff->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Staff member</th><th scope="col">Employee no.</th><th scope="col">Department / position</th><th scope="col">Employment</th><th scope="col">Contact</th><th scope="col">Status</th><th scope="col" class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($staff as $member)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $member->fullName() }}</div>
                            <small class="text-muted">{{ ucfirst($member->gender ?? '—') }}{{ $member->date_of_birth ? ' · '.$member->date_of_birth->age.' yrs' : '' }}</small>
                        </td>
                        <td><code>{{ $member->employee_no }}</code></td>
                        <td>
                            <div>{{ $member->department ?? '—' }}</div>
                            <small class="text-muted">{{ $member->position }}</small>
                        </td>
                        <td class="small">
                            {{ ucfirst(str_replace('_', ' ', $member->employment_type)) }}
                            <div class="text-muted">{{ $member->employment_date?->format('d M Y') }}</div>
                        </td>
                        <td class="small">
                            {{ $member->phone ?? '—' }}
                            <div class="text-muted">{{ $member->email }}</div>
                        </td>
                        <td><span class="badge-soft {{ $member->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($member->status) }}</span></td>
                        <td class="text-end">
                            @can('staff.manage')
                                <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#edit-{{ $member->id }}">Edit</button>
                                <div class="modal fade text-start" id="edit-{{ $member->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <form method="POST" action="{{ route('staff.update', $member) }}" class="modal-content">
                                            @csrf @method('PUT')
                                            <div class="modal-header"><h5 class="modal-title">Edit {{ $member->fullName() }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                                            <div class="modal-body">
                                                <div class="row g-2">
                                                    <div class="col-4"><label class="form-label">First name</label><input name="first_name" value="{{ $member->first_name }}" class="form-control form-control-sm" required aria-label="First name"></div>
                                                    <div class="col-4"><label class="form-label">Middle name</label><input name="middle_name" value="{{ $member->middle_name }}" class="form-control form-control-sm" aria-label="Middle name"></div>
                                                    <div class="col-4"><label class="form-label">Last name</label><input name="last_name" value="{{ $member->last_name }}" class="form-control form-control-sm" required aria-label="Last name"></div>
                                                    <div class="col-6"><label class="form-label">Employee no.</label><input name="employee_no" value="{{ $member->employee_no }}" class="form-control form-control-sm" required aria-label="Employee no."></div>
                                                    <div class="col-6"><label class="form-label">Position</label><input name="position" value="{{ $member->position }}" class="form-control form-control-sm" required aria-label="Position"></div>
                                                    <div class="col-6"><label class="form-label">Department</label><input name="department" value="{{ $member->department }}" class="form-control form-control-sm" aria-label="Department"></div>
                                                    <div class="col-6">
                                                        <label class="form-label">Employment type</label>
                                                        <select name="employment_type" class="form-select form-select-sm" aria-label="Employment type">
                                                            @foreach (['full_time', 'part_time', 'contract', 'volunteer'] as $type)
                                                                <option value="{{ $type }}" @selected($member->employment_type === $type)>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="col-6"><label class="form-label">Phone</label><input name="phone" value="{{ $member->phone }}" class="form-control form-control-sm" aria-label="Phone"></div>
                                                    <div class="col-6"><label class="form-label">Email</label><input type="email" name="email" value="{{ $member->email }}" class="form-control form-control-sm" aria-label="Email"></div>
                                                    <div class="col-6"><label class="form-label">Salary (ETB)</label><input type="number" step="0.01" name="salary" value="{{ $member->salary }}" class="form-control form-control-sm" aria-label="Salary (ETB)"></div>
                                                    <div class="col-6">
                                                        <label class="form-label">Status</label>
                                                        <select name="status" class="form-select form-select-sm" aria-label="Status">
                                                            @foreach (['active', 'inactive', 'suspended', 'terminated'] as $status)
                                                                <option value="{{ $status }}" @selected($member->status === $status)>{{ ucfirst($status) }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <input type="hidden" name="gender" value="{{ $member->gender }}">
                                                    <input type="hidden" name="date_of_birth" value="{{ $member->date_of_birth?->format('Y-m-d') }}">
                                                    <input type="hidden" name="employment_date" value="{{ $member->employment_date?->format('Y-m-d') }}">
                                                    <input type="hidden" name="address" value="{{ $member->address }}">
                                                </div>
                                            </div>
                                            <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Save changes</button></div>
                                        </form>
                                    </div>
                                </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-people" aria-hidden="true"></i>No staff records yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($staff->hasPages())
        <div class="card-body py-2">{{ $staff->links() }}</div>
    @endif
</div>

@can('staff.manage')
    <div class="modal fade" id="staffModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="POST" action="{{ route('staff.store') }}" class="modal-content">
                @csrf
                <div class="modal-header"><h5 class="modal-title">Add staff member</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label">First name *</label><input name="first_name" value="{{ old('first_name') }}" class="form-control form-control-sm" required aria-label="First name"></div>
                        <div class="col-md-4"><label class="form-label">Middle name</label><input name="middle_name" value="{{ old('middle_name') }}" class="form-control form-control-sm" aria-label="Middle name"></div>
                        <div class="col-md-4"><label class="form-label">Last name *</label><input name="last_name" value="{{ old('last_name') }}" class="form-control form-control-sm" required aria-label="Last name"></div>
                        <div class="col-md-4">
                            <label class="form-label">Gender</label>
                            <select name="gender" class="form-select form-select-sm" aria-label="Gender">
                                <option value="">Unspecified</option>
                                @foreach (['male', 'female', 'other'] as $gender)
                                    <option value="{{ $gender }}" @selected(old('gender') === $gender)>{{ ucfirst($gender) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label">Date of birth</label><input type="date" name="date_of_birth" value="{{ old('date_of_birth') }}" class="form-control form-control-sm" aria-label="Date of birth"></div>
                        <div class="col-md-4"><label class="form-label">Employee no.</label><input name="employee_no" value="{{ old('employee_no') }}" class="form-control form-control-sm" placeholder="Auto-generated if blank" aria-label="Employee no."></div>
                        <div class="col-md-4"><label class="form-label">Department</label><input name="department" value="{{ old('department') }}" class="form-control form-control-sm" aria-label="Department"></div>
                        <div class="col-md-4"><label class="form-label">Position *</label><input name="position" value="{{ old('position') }}" class="form-control form-control-sm" required aria-label="Position"></div>
                        <div class="col-md-4">
                            <label class="form-label">Employment type *</label>
                            <select name="employment_type" class="form-select form-select-sm" required aria-label="Employment type">
                                @foreach (['full_time' => 'Full time', 'part_time' => 'Part time', 'contract' => 'Contract', 'volunteer' => 'Volunteer'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('employment_type', 'full_time') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label">Employment date</label><input type="date" name="employment_date" value="{{ old('employment_date', now()->toDateString()) }}" class="form-control form-control-sm" aria-label="Employment date"></div>
                        <div class="col-md-4"><label class="form-label">Phone</label><input name="phone" value="{{ old('phone') }}" class="form-control form-control-sm" aria-label="Phone"></div>
                        <div class="col-md-4"><label class="form-label">Email</label><input type="email" name="email" value="{{ old('email') }}" class="form-control form-control-sm" aria-label="Email"></div>
                        <div class="col-md-4"><label class="form-label">Salary (ETB)</label><input type="number" step="0.01" min="0" name="salary" value="{{ old('salary') }}" class="form-control form-control-sm" aria-label="Salary (ETB)"></div>
                        <div class="col-md-4">
                            <label class="form-label">Status *</label>
                            <select name="status" class="form-select form-select-sm" required aria-label="Status">
                                @foreach (['active', 'inactive', 'suspended', 'terminated'] as $status)
                                    <option value="{{ $status }}" @selected(old('status', 'active') === $status)>{{ ucfirst($status) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-8"><label class="form-label">Address</label><input name="address" value="{{ old('address') }}" class="form-control form-control-sm" aria-label="Address"></div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="create_account" value="1" id="createAccount" @checked(old('create_account'))>
                                <label class="form-check-label small" for="createAccount">Create a portal login for this staff member</label>
                            </div>
                            <div class="mt-2">
                                <label class="form-label small">Role (if creating an account)</label>
                                <select name="role_slug" class="form-select form-select-sm" aria-label="Role (if creating an account)">
                                    <option value="">Select role…</option>
                                    @foreach (['registrar' => 'Registrar', 'finance_officer' => 'Finance officer', 'hr_officer' => 'HR officer', 'librarian' => 'Librarian', 'ict_admin' => 'ICT administrator', 'school_admin' => 'School administrator'] as $value => $label)
                                        <option value="{{ $value }}" @selected(old('role_slug') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Add staff member</button></div>
            </form>
        </div>
    </div>
@endcan
@endsection
