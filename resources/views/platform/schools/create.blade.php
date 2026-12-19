@extends('layouts.app')

@section('title', 'Register school')
@section('header', 'Register a school')
@section('subtitle', 'The school administrator account and default settings are created automatically.')
@section('actions')
    <a href="{{ route('platform.schools.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Back</a>
@endsection

@section('content')
<form method="POST" action="{{ route('platform.schools.store') }}" novalidate>
    @csrf
    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-building me-1" aria-hidden="true"></i> School profile</div>
                <div class="card-body">
                    @include('platform.schools._form')
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-person-badge me-1" aria-hidden="true"></i> School administrator</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="admin_name">Full name</label>
                        <input type="text" class="form-control" id="admin_name" name="admin_name" value="{{ old('admin_name') }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="admin_email">Email</label>
                        <input type="email" class="form-control" id="admin_email" name="admin_email" value="{{ old('admin_email') }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="admin_username">Username <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" class="form-control" id="admin_username" name="admin_username" value="{{ old('admin_username') }}">
                        <div class="form-text">If left blank, a username is generated from the email address.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="admin_phone">Phone</label>
                        <input type="text" class="form-control" id="admin_phone" name="admin_phone" value="{{ old('admin_phone') }}">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="admin_password">Initial password <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" class="form-control" id="admin_password" name="admin_password" minlength="10">
                        <div class="form-text">Leave blank to generate a temporary password that is shown once after registration and must be changed at first sign-in.</div>
                    </div>
                </div>
                <div class="card-footer bg-white d-grid">
                    <button class="btn btn-primary"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Register school & create administrator</button>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection
