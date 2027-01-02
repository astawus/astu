@extends('layouts.app')

@section('title', 'New guardian')
@section('header', 'Add a guardian')
@section('subtitle', 'Create a guardian record and link the first student.')

@section('actions')
    <a href="{{ route('guardians.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to guardians</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <strong>Please fix the following:</strong>
        <ul class="mb-0 small">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ route('guardians.store') }}">
    @csrf
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-person me-1" aria-hidden="true"></i> Guardian details</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="guardian-full-name">Full name *</label>
                            <input id="guardian-full-name" name="full_name" value="{{ old('full_name') }}" class="form-control" maxlength="150" required aria-label="Full name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="guardian-phone">Phone *</label>
                            <input id="guardian-phone" name="phone" value="{{ old('phone') }}" class="form-control" maxlength="30" required placeholder="+251911234567" aria-label="Phone">
                            <div class="form-text">7 to 15 digits, optionally starting with +. Spaces, dashes and brackets are removed automatically.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="guardian-alt-phone">Alternate phone</label>
                            <input id="guardian-alt-phone" name="alt_phone" value="{{ old('alt_phone') }}" class="form-control" maxlength="30" aria-label="Alternate phone">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="guardian-email">Email</label>
                            <input id="guardian-email" type="email" name="email" value="{{ old('email') }}" class="form-control" maxlength="150" aria-label="Email">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="guardian-address">Address</label>
                            <input id="guardian-address" name="address" value="{{ old('address') }}" class="form-control" maxlength="255" aria-label="Address">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="guardian-language">Language</label>
                            <input id="guardian-language" name="language" value="{{ old('language') }}" class="form-control" maxlength="40" aria-label="Language">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="guardian-preferred-channel">Preferred contact channel *</label>
                            <select id="guardian-preferred-channel" name="preferred_channel" class="form-select" required aria-label="Preferred contact channel">
                                @foreach (\App\Services\GuardianManagementService::PREFERRED_CHANNELS as $channel)
                                    <option value="{{ $channel }}" @selected(old('preferred_channel', 'sms') === $channel)>{{ ucfirst($channel) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6 d-flex align-items-center">
                            <div class="form-check mt-4">
                                <input class="form-check-input" type="checkbox" name="phone_verified" value="1" id="guardian-phone-verified" @checked(old('phone_verified')) aria-label="Phone verified">
                                <label class="form-check-label small" for="guardian-phone-verified">I have confirmed this phone belongs to the guardian (enables absence SMS)</label>
                            </div>
                        </div>
                    </div>
                    <p class="form-text mt-3 mb-0">Guardian records are shared across the system and matched by phone number. If this phone number already exists for a guardian, open that guardian profile and link the student there instead of creating a duplicate.</p>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i> Link to student</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="guardian-student">Student *</label>
                            <select id="guardian-student" name="student_id" class="form-select" required aria-label="Student">
                                <option value="">Select a student</option>
                                @foreach ($students as $student)
                                    <option value="{{ $student->id }}" @selected((string) old('student_id') === (string) $student->id)>{{ $student->student_number }} - {{ $student->fullName() }}</option>
                                @endforeach
                            </select>
                            @if ($students->isEmpty())
                                <div class="form-text text-danger">There are no current students in this school. Admit a student first.</div>
                            @endif
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="guardian-relationship">Relationship *</label>
                            <input id="guardian-relationship" name="relationship" value="{{ old('relationship', 'guardian') }}" class="form-control" maxlength="40" required list="guardian-relationship-options" aria-label="Relationship">
                            <datalist id="guardian-relationship-options">
                                @foreach (['father', 'mother', 'guardian', 'grandparent', 'sibling', 'relative', 'uncle', 'aunt', 'other'] as $relationship)
                                    <option value="{{ $relationship }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_primary" value="1" id="guardian-is-primary" @checked(old('is_primary')) aria-label="Primary contact">
                                <label class="form-check-label small" for="guardian-is-primary">Primary contact for the student</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_emergency" value="1" id="guardian-is-emergency" @checked(old('is_emergency')) aria-label="Emergency contact">
                                <label class="form-check-label small" for="guardian-is-emergency">Emergency contact</label>
                            </div>
                            <div class="form-text">The first guardian linked to a student becomes primary automatically.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <button class="btn btn-primary w-100"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Create guardian</button>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection
