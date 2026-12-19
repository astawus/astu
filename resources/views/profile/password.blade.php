@extends('layouts.app')

@section('title', 'Change password')
@section('header', 'Change password')
@section('subtitle', 'Choose a strong password of at least 10 characters including letters and numbers.')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body p-4">
                @if ($user->must_change_password)
                    <div class="alert alert-warning">
                        <i class="bi bi-shield-exclamation me-1" aria-hidden="true"></i>
                        You are using a temporary password. You must set a new password before using the platform.
                    </div>
                @endif

                <form method="POST" action="{{ route('profile.password.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="mb-3">
                        <label class="form-label" for="current_password">Current password</label>
                        <input type="password" class="form-control @error('current_password') is-invalid @enderror"
                               id="current_password" name="current_password" required autocomplete="current-password">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="password">New password</label>
                        <input type="password" class="form-control @error('password') is-invalid @enderror"
                               id="password" name="password" required autocomplete="new-password">
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="password_confirmation">Confirm new password</label>
                        <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" required autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="bi bi-key me-1" aria-hidden="true"></i> Update password</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
