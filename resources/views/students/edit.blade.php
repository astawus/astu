@extends('layouts.app')

@section('title', 'Edit '.$student->fullName())
@section('header', 'Edit student')
@section('subtitle', $student->fullName().' · '.$student->student_number)

@section('actions')
    <a href="{{ route('students.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to profile</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ route('students.update', $student) }}" enctype="multipart/form-data">
    @csrf @method('PUT')
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><i class="bi bi-person me-1" aria-hidden="true"></i> Student details</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label">First name *</label><input name="first_name" value="{{ old('first_name', $student->first_name) }}" class="form-control" required aria-label="First name"></div>
                        <div class="col-md-4"><label class="form-label">Middle name</label><input name="middle_name" value="{{ old('middle_name', $student->middle_name) }}" class="form-control" aria-label="Middle name"></div>
                        <div class="col-md-4"><label class="form-label">Last name *</label><input name="last_name" value="{{ old('last_name', $student->last_name) }}" class="form-control" required aria-label="Last name"></div>
                        <div class="col-md-4">
                            <label class="form-label">Gender *</label>
                            <select name="gender" class="form-select" required aria-label="Gender">
                                @foreach (['male', 'female', 'other'] as $gender)
                                    <option value="{{ $gender }}" @selected(old('gender', $student->gender) === $gender)>{{ ucfirst($gender) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label">Date of birth</label><input type="date" name="date_of_birth" value="{{ old('date_of_birth', $student->date_of_birth?->format('Y-m-d')) }}" class="form-control" aria-label="Date of birth"></div>
                        <div class="col-md-4"><label class="form-label">Nationality</label><input name="nationality" value="{{ old('nationality', $student->nationality) }}" class="form-control" aria-label="Nationality"></div>
                        <div class="col-md-4"><label class="form-label">National ID</label><input name="national_id" value="{{ old('national_id', $student->national_id) }}" class="form-control" aria-label="National ID"></div>
                        <div class="col-md-4"><label class="form-label">Registration number</label><input name="registration_number" value="{{ old('registration_number', $student->registration_number) }}" class="form-control" maxlength="40" aria-label="Registration number"><div class="form-text">Defaults to the student ID on rosters when left blank.</div></div>
                        <div class="col-md-4"><label class="form-label">Language</label><input name="language" value="{{ old('language', $student->language) }}" class="form-control" aria-label="Language"></div>
                        <div class="col-md-4"><label class="form-label">Photo</label><input type="file" name="photo" accept="image/*" class="form-control" aria-label="Photo"></div>
                        <div class="col-md-4"><label class="form-label">Region</label><input name="region" value="{{ old('region', $student->region) }}" class="form-control" aria-label="Region"></div>
                        <div class="col-md-4"><label class="form-label">Zone</label><input name="zone" value="{{ old('zone', $student->zone) }}" class="form-control" aria-label="Zone"></div>
                        <div class="col-md-4"><label class="form-label">Woreda</label><input name="woreda" value="{{ old('woreda', $student->woreda) }}" class="form-control" aria-label="Woreda"></div>
                        <div class="col-md-4"><label class="form-label">City / town</label><input name="city" value="{{ old('city', $student->city) }}" class="form-control" aria-label="City / town"></div>
                        <div class="col-md-8"><label class="form-label">Address</label><input name="address" value="{{ old('address', $student->address) }}" class="form-control" aria-label="Address"></div>
                        <div class="col-md-4"><label class="form-label">Living with</label><input name="living_with" value="{{ old('living_with', data_get($student->sociodemographic, 'living_with')) }}" class="form-control" aria-label="Living with"></div>
                        <div class="col-md-4"><label class="form-label">Household size</label><input type="number" name="household_size" min="1" max="40" value="{{ old('household_size', data_get($student->sociodemographic, 'household_size')) }}" class="form-control" aria-label="Household size"></div>
                        <div class="col-md-4"><label class="form-label">Residence type</label><input name="residence_type" value="{{ old('residence_type', data_get($student->sociodemographic, 'residence_type')) }}" class="form-control" aria-label="Residence type"></div>
                        <div class="col-12"><label class="form-label">Support needs</label><textarea name="support_needs" rows="2" class="form-control" aria-label="Support needs">{{ old('support_needs', data_get($student->support_needs, 'notes')) }}</textarea></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-gear me-1" aria-hidden="true"></i> Status</div>
                <div class="card-body">
                    <label class="form-label">Student status</label>
                    <select name="status" class="form-select mb-3" aria-label="Student status">
                        @foreach (['active', 'transferred', 'graduated', 'archived'] as $status)
                            <option value="{{ $status }}" @selected(old('status', $student->status) === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                    <div class="d-grid gap-2">
                        <button class="btn btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save changes</button>
                        <a href="{{ route('students.show', $student) }}" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                    <hr>
                    <p class="form-text mb-0">Changing status affects portal access and future attendance lists. Historical records are retained.</p>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection
