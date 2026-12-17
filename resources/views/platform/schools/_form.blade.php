@php($school = $school ?? null)
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label" for="name">School name</label>
        <input type="text" class="form-control" id="name" name="name" value="{{ old('name', $school->name ?? '') }}" required>
    </div>
    <div class="col-md-3">
        <label class="form-label" for="code">School code</label>
        <input type="text" class="form-control text-uppercase" id="code" name="code" value="{{ old('code', $school->code ?? '') }}" required>
    </div>
    <div class="col-md-3">
        <label class="form-label" for="type">School type</label>
        <select class="form-select" id="type" name="type" required>
            @foreach (['secondary' => 'Secondary', 'primary' => 'Primary', 'combined' => 'Primary & Secondary', 'other' => 'Other'] as $value => $label)
                <option value="{{ $value }}" @selected(old('type', $school->type ?? 'secondary') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="registration_number">Registration number</label>
        <input type="text" class="form-control" id="registration_number" name="registration_number" value="{{ old('registration_number', $school->registration_number ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="established_year">Established year</label>
        <input type="number" class="form-control" id="established_year" name="established_year" min="1800" max="2100" value="{{ old('established_year', $school->established_year ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="principal_name">Principal name</label>
        <input type="text" class="form-control" id="principal_name" name="principal_name" value="{{ old('principal_name', $school->principal_name ?? '') }}">
    </div>

    <div class="col-md-4">
        <label class="form-label" for="region">Region</label>
        <input type="text" class="form-control" id="region" name="region" value="{{ old('region', $school->region ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="zone">Zone</label>
        <input type="text" class="form-control" id="zone" name="zone" value="{{ old('zone', $school->zone ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="woreda">Woreda</label>
        <input type="text" class="form-control" id="woreda" name="woreda" value="{{ old('woreda', $school->woreda ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="city">City / locality</label>
        <input type="text" class="form-control" id="city" name="city" value="{{ old('city', $school->city ?? '') }}">
    </div>
    <div class="col-md-8">
        <label class="form-label" for="address">Address</label>
        <input type="text" class="form-control" id="address" name="address" value="{{ old('address', $school->address ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="telephone">Telephone</label>
        <input type="text" class="form-control" id="telephone" name="telephone" value="{{ old('telephone', $school->telephone ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="official_email">Official email</label>
        <input type="email" class="form-control" id="official_email" name="official_email" value="{{ old('official_email', $school->official_email ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="website">Website</label>
        <input type="url" class="form-control" id="website" name="website" value="{{ old('website', $school->website ?? '') }}" placeholder="https://">
    </div>
    <div class="col-12">
        <label class="form-label" for="description">Description</label>
        <textarea class="form-control" id="description" name="description" rows="3">{{ old('description', $school->description ?? '') }}</textarea>
    </div>
</div>
