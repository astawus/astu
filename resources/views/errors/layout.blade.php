<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.theme-init')
    <title>@yield('title', 'Error') · IEMS</title>
    <link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/app.css') }}" rel="stylesheet">
    @include('partials.pwa')
</head>
<body class="bg-light">
<a class="skip-link" href="#main-content">Skip to main content</a>
<main class="container py-5 iems-maxw-640" id="main-content" tabindex="-1">
    <div class="d-flex justify-content-end mb-2">
        @include('partials.theme-toggle')
    </div>
    <div class="text-center mb-4">
        <a class="text-decoration-none fw-bold d-inline-flex align-items-center gap-2 mb-4 iems-text-navy" href="{{ url('/') }}">
            <span class="d-inline-flex align-items-center justify-content-center rounded-3 text-white iems-mark-38"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i></span>
            <span>IEMS</span>
        </a>
        <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-white border mb-3 iems-icon-84">
            <i class="bi @yield('icon', 'bi-exclamation-triangle') fs-1 text-secondary" aria-hidden="true"></i>
        </div>
        <div class="display-6 fw-bold">@yield('code', 'Error')</div>
        <h1 class="h4 mt-1">@yield('heading', 'Something went wrong')</h1>
        <p class="text-muted">@yield('message', 'The request could not be completed.')</p>
    </div>
    <div class="d-flex justify-content-center gap-2">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Go back</a>
        <a href="{{ url('/') }}" class="btn btn-sm btn-primary"><i class="bi bi-house me-1" aria-hidden="true"></i>Home</a>
        @auth
            <a href="{{ url('/dashboard') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-speedometer2 me-1" aria-hidden="true"></i>Dashboard</a>
        @endauth
    </div>
</main>
<script src="{{ asset('assets/app.js') }}"></script>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
