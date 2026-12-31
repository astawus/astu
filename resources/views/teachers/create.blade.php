@extends('layouts.app')

@section('title', 'Add teacher')
@section('header', 'Add a teacher')
@section('subtitle', 'Create the staff record first; a portal account can be created afterwards.')

@section('actions')
    <a href="{{ route('teachers.index') }}" class="btn btn-sm btn-outline-secondary">Back to teachers</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ route('teachers.store') }}" class="mx-auto iems-maxw-760">
    @csrf
    <div class="card">
        <div class="card-header"><i class="bi bi-person-video3 me-1" aria-hidden="true"></i> Teacher details</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label">First name *</label><input name="first_name" value="{{ old('first_name') }}" class="form-control" required aria-label="First name"></div>
                <div class="col-md-4"><label class="form-label">Middle name</label><input name="middle_name" value="{{ old('middle_name') }}" class="form-control" aria-label="Middle name"></div>
                <div class="col-md-4"><label class="form-label">Last name *</label><input name="last_name" value="{{ old('last_name') }}" class="form-control" required aria-label="Last name"></div>
                <div class="col-md-4">
                    <label class="form-label">Gender *</label>
                    <select name="gender" class="form-select" required aria-label="Gender">
                        @foreach (['male', 'female', 'other'] as $gender)
                            <option value="{{ $gender }}" @selected(old('gender') === $gender)>{{ ucfirst($gender) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Marital status</label>
                    <select name="marital_status" class="form-select" aria-label="Marital status">
                        <option value="">Not specified</option>
                        <option value="unmarried" @selected(old('marital_status') === 'unmarried')>Unmarried</option>
                        <option value="married" @selected(old('marital_status') === 'married')>Married</option>
                    </select>
                    <div class="form-text">Used for female teacher titles: Miss (unmarried) or Mrs. (married).</div>
                </div>
                <div class="col-md-4"><label class="form-label">Phone</label><input name="phone" value="{{ old('phone') }}" class="form-control" aria-label="Phone"></div>
                <div class="col-md-4"><label class="form-label">Email</label><input type="email" name="email" value="{{ old('email') }}" class="form-control" aria-label="Email"></div>
                <div class="col-md-6"><label class="form-label">Qualification</label><input name="qualification" value="{{ old('qualification') }}" class="form-control" placeholder="B.Ed, MSc…" aria-label="Qualification"></div>
                <div class="col-md-6"><label class="form-label">Specialization</label><input name="specialization" value="{{ old('specialization') }}" class="form-control" placeholder="Mathematics, Physics…" aria-label="Specialization"></div>
                <div class="col-md-6"><label class="form-label">Employment date</label><input type="date" name="employment_date" value="{{ old('employment_date', now()->toDateString()) }}" class="form-control" aria-label="Employment date"></div>
                <div class="col-md-6"><label class="form-label">Employee number</label><input name="employee_no" value="{{ old('employee_no') }}" class="form-control" placeholder="Leave blank to auto-generate" aria-label="Employee number"></div>
                <div class="col-md-6">
                    <label class="form-label">Status *</label>
                    <select name="status" class="form-select" required aria-label="Status">
                        @foreach (['active', 'inactive', 'suspended'] as $status)
                            <option value="{{ $status }}" @selected(old('status', 'active') === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6"><label class="form-label">Address</label><input name="address" value="{{ old('address') }}" class="form-control" aria-label="Address"></div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('teachers.index') }}" class="btn btn-sm btn-outline-secondary">Cancel</a>
            <button class="btn btn-sm btn-primary">Save teacher</button>
        </div>
    </div>
</form>
@endsection
