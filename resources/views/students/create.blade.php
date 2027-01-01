@extends('layouts.app')

@section('title', 'Admit student')
@section('header', 'Admit a student')
@section('subtitle', 'Create one authoritative student identity for SMS and LMS use.')

@section('actions')
    <a href="{{ route('students.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to students</a>
@endsection

@section('content')
@if (! empty($duplicates))
    <div class="alert alert-warning">
        <h6 class="alert-heading"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Possible duplicate student</h6>
        <p class="small mb-2">The school already has a student with the same name and date of birth. Check before admitting:</p>
        <ul class="small mb-0">
            @foreach ($duplicates as $duplicate)
                <li><a href="{{ url('/students/'.$duplicate['id']) }}">{{ $duplicate['name'] }}</a> — {{ $duplicate['number'] }} (DOB {{ $duplicate['dob'] ?? 'unknown' }})</li>
            @endforeach
        </ul>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger">
        <strong>Please fix the following:</strong>
        <ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" action="{{ route('students.store') }}" enctype="multipart/form-data">
    @csrf
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-person me-1" aria-hidden="true"></i> Student details</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label">First name *</label><input name="first_name" value="{{ old('first_name') }}" class="form-control" required aria-label="First name"></div>
                        <div class="col-md-4"><label class="form-label">Middle name</label><input name="middle_name" value="{{ old('middle_name') }}" class="form-control" aria-label="Middle name"></div>
                        <div class="col-md-4"><label class="form-label">Last name *</label><input name="last_name" value="{{ old('last_name') }}" class="form-control" required aria-label="Last name"></div>
                        <div class="col-md-4">
                            <label class="form-label">Gender *</label>
                            <select name="gender" class="form-select" required aria-label="Gender">
                                <option value="">Select…</option>
                                @foreach (['male', 'female', 'other'] as $gender)
                                    <option value="{{ $gender }}" @selected(old('gender') === $gender)>{{ ucfirst($gender) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label">Date of birth</label><input type="date" name="date_of_birth" value="{{ old('date_of_birth') }}" class="form-control" aria-label="Date of birth"></div>
                        <div class="col-md-4"><label class="form-label">Nationality</label><input name="nationality" value="{{ old('nationality', 'Ethiopian') }}" class="form-control" aria-label="Nationality"></div>
                        <div class="col-md-4"><label class="form-label">National ID</label><input name="national_id" value="{{ old('national_id') }}" class="form-control" aria-label="National ID"></div>
                        <div class="col-md-4"><label class="form-label">Registration number</label><input name="registration_number" value="{{ old('registration_number') }}" class="form-control" maxlength="40" aria-label="Registration number"><div class="form-text">Optional school registration number. Defaults to the student ID on rosters.</div></div>
                        <div class="col-md-4"><label class="form-label">Language</label><input name="language" value="{{ old('language', 'English') }}" class="form-control" aria-label="Language"></div>
                        <div class="col-md-4"><label class="form-label">Photo</label><input type="file" name="photo" accept="image/*" class="form-control" aria-label="Photo"></div>
                        <div class="col-md-4"><label class="form-label">Region</label><input name="region" value="{{ old('region') }}" class="form-control" aria-label="Region"></div>
                        <div class="col-md-4"><label class="form-label">Zone</label><input name="zone" value="{{ old('zone') }}" class="form-control" aria-label="Zone"></div>
                        <div class="col-md-4"><label class="form-label">Woreda</label><input name="woreda" value="{{ old('woreda') }}" class="form-control" aria-label="Woreda"></div>
                        <div class="col-md-4"><label class="form-label">City / town</label><input name="city" value="{{ old('city') }}" class="form-control" aria-label="City / town"></div>
                        <div class="col-md-8"><label class="form-label">Address</label><input name="address" value="{{ old('address') }}" class="form-control" aria-label="Address"></div>
                        <div class="col-md-4"><label class="form-label">Living with</label><input name="living_with" value="{{ old('living_with') }}" class="form-control" placeholder="Both parents, relative…" aria-label="Living with"></div>
                        <div class="col-md-4"><label class="form-label">Household size</label><input type="number" name="household_size" value="{{ old('household_size') }}" min="1" max="40" class="form-control" aria-label="Household size"></div>
                        <div class="col-md-4"><label class="form-label">Residence type</label><input name="residence_type" value="{{ old('residence_type') }}" class="form-control" placeholder="Urban, rural…" aria-label="Residence type"></div>
                        <div class="col-12"><label class="form-label">Support needs</label><textarea name="support_needs" rows="2" class="form-control" aria-label="Support needs">{{ old('support_needs') }}</textarea></div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="bi bi-telephone me-1" aria-hidden="true"></i> Guardians</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label">Primary guardian name *</label><input name="guardian_name" value="{{ old('guardian_name') }}" class="form-control" required aria-label="Primary guardian name"></div>
                        <div class="col-md-4"><label class="form-label">Guardian phone *</label><input name="guardian_phone" value="{{ old('guardian_phone') }}" class="form-control" placeholder="09xxxxxxxx" required aria-label="Guardian phone"></div>
                        <div class="col-md-4">
                            <label class="form-label">Relationship *</label>
                            <select name="guardian_relationship" class="form-select" required aria-label="Relationship">
                                @foreach (['father', 'mother', 'guardian', 'grandparent', 'sibling', 'relative', 'other'] as $relationship)
                                    <option value="{{ $relationship }}" @selected(old('guardian_relationship') === $relationship)>{{ ucfirst($relationship) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6"><label class="form-label">Guardian email</label><input type="email" name="guardian_email" value="{{ old('guardian_email') }}" class="form-control" aria-label="Guardian email"></div>
                        <div class="col-md-6"><label class="form-label">Guardian address</label><input name="guardian_address" value="{{ old('guardian_address') }}" class="form-control" aria-label="Guardian address"></div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="guardian_verified" value="1" id="guardianVerified" @checked(old('guardian_verified'))>
                                <label class="form-check-label small" for="guardianVerified">I have confirmed this phone number belongs to the guardian (enables automatic absence SMS)</label>
                            </div>
                        </div>
                        <div class="col-md-6"><label class="form-label">Father name</label><input name="father_name" value="{{ old('father_name') }}" class="form-control" aria-label="Father name"></div>
                        <div class="col-md-6"><label class="form-label">Father phone</label><input name="father_phone" value="{{ old('father_phone') }}" class="form-control" aria-label="Father phone"></div>
                        <div class="col-md-6"><label class="form-label">Mother name</label><input name="mother_name" value="{{ old('mother_name') }}" class="form-control" aria-label="Mother name"></div>
                        <div class="col-md-6"><label class="form-label">Mother phone</label><input name="mother_phone" value="{{ old('mother_phone') }}" class="form-control" aria-label="Mother phone"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Placement</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Academic year *</label>
                            <select name="academic_year_id" class="form-select" required aria-label="Academic year">
                                @foreach ($years as $year)
                                    <option value="{{ $year->id }}" @selected(old('academic_year_id', $currentYear?->id) == $year->id)>{{ $year->name }}{{ $year->is_current ? ' (current)' : '' }}</option>
                                @endforeach
                            </select>
                            @if ($years->isEmpty())
                                <div class="form-text text-danger">Create an academic year first.</div>
                            @endif
                        </div>
                        <div class="col-12">
                            <label class="form-label">Grade *</label>
                            <select name="grade_level_id" id="gradeSelect" class="form-select" required aria-label="Grade">
                                <option value="">Select grade…</option>
                                @foreach ($grades as $grade)
                                    <option value="{{ $grade->id }}" @selected(old('grade_level_id') == $grade->id)>{{ $grade->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Section</label>
                            <select name="section_id" id="sectionSelect" class="form-select" aria-label="Section">
                                <option value="">Unassigned</option>
                                @foreach ($grades as $grade)
                                    @foreach ($grade->sections as $section)
                                        <option value="{{ $section->id }}" data-grade="{{ $grade->id }}" @selected(old('section_id') == $section->id)>{{ $section->name }}</option>
                                    @endforeach
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6"><label class="form-label">Roll number</label><input name="roll_number" value="{{ old('roll_number') }}" class="form-control" aria-label="Roll number"></div>
                        <div class="col-6"><label class="form-label">Admission date</label><input type="date" name="admission_date" value="{{ old('admission_date', now()->toDateString()) }}" class="form-control" aria-label="Admission date"></div>
                        <div class="col-12">
                            <label class="form-label">Admission category</label>
                            <select name="admission_category" class="form-select" aria-label="Admission category">
                                @foreach (['regular', 'transfer', 'repeater', 'special'] as $category)
                                    <option value="{{ $category }}" @selected(old('admission_category') === $category)>{{ ucfirst($category) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12"><label class="form-label">Previous school</label><input name="previous_school" value="{{ old('previous_school') }}" class="form-control" aria-label="Previous school"></div>
                        <div class="col-12"><label class="form-label">Previous grade</label><input name="previous_grade" value="{{ old('previous_grade') }}" class="form-control" aria-label="Previous grade"></div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="confirm_duplicate" value="1" id="confirmDuplicate" @checked(old('confirm_duplicate'))>
                        <label class="form-check-label small" for="confirmDuplicate">Confirm duplicate admission if a matching student exists</label>
                    </div>
                    <button class="btn btn-primary w-100"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Admit student</button>
                    <p class="form-text mb-0 mt-2">The student number, enrolment and guardian links are created in one transaction.</p>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script nonce="@cspNonce">
    (function () {
        const grade = document.getElementById('gradeSelect');
        const sections = document.getElementById('sectionSelect');
        if (!grade || !sections) return;
        const all = Array.from(sections.querySelectorAll('option[data-grade]'));
        function filter() {
            const value = grade.value;
            all.forEach(option => {
                const match = option.dataset.grade === value;
                option.hidden = !match;
                option.disabled = !match;
                if (!match && option.selected) sections.value = '';
            });
        }
        grade.addEventListener('change', filter);
        filter();
    })();
</script>
@endpush
