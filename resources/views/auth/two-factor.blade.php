<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Two-factor verification - {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
</head>
<body>
<div class="login-page">
    <div class="login-card p-4 p-md-5">
        <div class="login-brand mb-4">
            <div class="logo"><i class="bi bi-shield-lock"></i></div>
            <div>
                <div class="fw-bold" style="color:#0f2b46">Two-factor verification</div>
                <small class="text-muted">Enter a code from your authenticator app</small>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <p class="small text-muted mb-4">
            Enter the current 6-digit code from your authenticator app. If you cannot access the app, enter one of your saved recovery codes instead.
        </p>

        <form method="POST" action="{{ route('two-factor.verify') }}" novalidate>
            @csrf
            <div class="mb-4">
                <label class="form-label" for="code">Authentication code</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-shield-check"></i></span>
                    <input type="text" class="form-control @error('code') is-invalid @enderror" id="code" name="code"
                           required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="30" placeholder="123456 or recovery code">
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2">
                <i class="bi bi-box-arrow-in-right me-1"></i> Verify and sign in
            </button>
        </form>

        <div class="text-center mt-4 small">
            <a href="{{ route('login') }}">Use a different account</a>
        </div>
    </div>
</div>
<script src="{{ asset('assets/app.js') }}"></script>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
