<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.theme-init')
    <title>Sign in · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    @include('partials.pwa')
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<main class="login-page" id="main-content" tabindex="-1">
    <div class="login-card p-4 p-md-5">
        <div class="login-brand mb-4">
            <div class="logo" aria-hidden="true">IE</div>
            <div>
                <h1 class="h6 fw-bold iems-text-navy mb-0">Integrated Education Management System</h1>
                <small class="text-muted">One platform · Multiple schools</small>
            </div>
            @include('partials.theme-toggle', ['class' => 'btn btn-sm btn-light ms-auto flex-shrink-0'])
        </div>

        @if ($errors->any())
            <div class="alert alert-danger" role="alert" aria-atomic="true">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @if (session('status'))
            <div class="alert alert-success" role="status" aria-atomic="true">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('login.attempt') }}" novalidate>
            @csrf
            <div class="mb-3">
                <label class="form-label" for="login">Email or username</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-person" aria-hidden="true"></i></span>
                    <input type="text" class="form-control @error('login') is-invalid @enderror" id="login" name="login"
                           value="{{ old('login') }}" required autofocus autocomplete="username" placeholder="e.g. admin or you@school.edu">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-lock" aria-hidden="true"></i></span>
                    <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password">
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-4">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                    <label class="form-check-label small" for="remember">Remember me</label>
                </div>
                <a href="{{ route('public.home') }}" class="small">Back to public site</a>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2">
                <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i> Sign in
            </button>
        </form>

        <div class="text-center mt-4 small text-muted">
            Student, parent, teacher and administrator accounts are issued by your school.
        </div>
    </div>
</main>
<script src="{{ asset('assets/app.js') }}"></script>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
