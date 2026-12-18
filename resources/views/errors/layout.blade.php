<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Error') · IEMS</title>
    <link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/app.css') }}" rel="stylesheet">
</head>
<body class="bg-light">
<main class="container py-5" style="max-width:640px">
    <div class="text-center mb-4">
        <a class="text-decoration-none fw-bold d-inline-flex align-items-center gap-2 mb-4" href="{{ url('/') }}" style="color:#0f2b46">
            <span class="d-inline-flex align-items-center justify-content-center rounded-3 text-white" style="width:38px;height:38px;background:#0f2b46"><i class="bi bi-mortarboard-fill"></i></span>
            <span>IEMS</span>
        </a>
        <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-white border mb-3" style="width:84px;height:84px">
            <i class="bi @yield('icon', 'bi-exclamation-triangle') fs-1 text-secondary"></i>
        </div>
        <div class="display-6 fw-bold">@yield('code', 'Error')</div>
        <h1 class="h4 mt-1">@yield('heading', 'Something went wrong')</h1>
        <p class="text-muted">@yield('message', 'The request could not be completed.')</p>
    </div>
    <div class="d-flex justify-content-center gap-2">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Go back</a>
        <a href="{{ url('/') }}" class="btn btn-sm btn-primary"><i class="bi bi-house me-1"></i>Home</a>
        @auth
            <a href="{{ url('/dashboard') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-speedometer2 me-1"></i>Dashboard</a>
        @endauth
    </div>
</main>
<script src="{{ asset('assets/app.js') }}"></script>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
