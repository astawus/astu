@extends('layouts.app')

@section('title', 'Edit guardian')
@section('header', 'Edit guardian')
@section('subtitle', $guardian->full_name)

@section('actions')
    <a href="{{ route('guardians.show', $guardian) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to guardian</a>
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

<form method="POST" action="{{ route('guardians.update', $guardian) }}">
    @csrf
    @method('PUT')
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><i class="bi bi-person me-1" aria-hidden="true"></i> Guardian details</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="guardian-full-name">Full name *</label>
                            <input id="guardian-full-name" name="full_name" value="{{ old('full_name', $guardian->full_name) }}" class="form-control" maxlength="150" required aria-label="Full name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="guardian-phone">Phone *</label>
                            <input id="guardian-phone" name="phone" value="{{ old('phone', $guardian->phone) }}" class="form-control" maxlength="30" required aria-label="Phone">
                            <div class="form-text">Changing the phone number resets phone verification until the new number is confirmed.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="guardian-alt-phone">Alternate phone</label>
                            <input id="guardian-alt-phone" name="alt_phone" value="{{ old('alt_phone', $guardian->alt_phone) }}" class="form-control" maxlength="30" aria-label="Alternate phone">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="guardian-email">Email</label>
                            <input id="guardian-email" type="email" name="email" value="{{ old('email', $guardian->email) }}" class="form-control" maxlength="150" aria-label="Email">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="guardian-address">Address</label>
                            <input id="guardian-address" name="address" value="{{ old('address', $guardian->address) }}" class="form-control" maxlength="255" aria-label="Address">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="guardian-language">Language</label>
                            <input id="guardian-language" name="language" value="{{ old('language', $guardian->language) }}" class="form-control" maxlength="40" aria-label="Language">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="guardian-preferred-channel">Preferred contact channel *</label>
                            <select id="guardian-preferred-channel" name="preferred_channel" class="form-select" required aria-label="Preferred contact channel">
                                @foreach (\App\Services\GuardianManagementService::PREFERRED_CHANNELS as $channel)
                                    <option value="{{ $channel }}" @selected(old('preferred_channel', $guardian->preferred_channel) === $channel)>{{ ucfirst($channel) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-body">
                    <p class="small text-muted">Phone changes apply to all students linked to this guardian across the system.</p>
                    <button class="btn btn-primary w-100"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Save changes</button>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection
