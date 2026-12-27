<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.theme-init')
    <title>{{ $school->name }} · IEMS</title>
    <link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/app.css') }}" rel="stylesheet">
    @include('partials.pwa')
</head>
<body class="bg-light">
<a class="skip-link" href="#main-content">Skip to main content</a>
<nav class="navbar navbar-expand-lg bg-white border-bottom" aria-label="Primary navigation">
    <div class="container py-2">
        <a class="navbar-brand fw-bold iems-text-navy" href="{{ route('public.home') }}"><i class="bi bi-mortarboard-fill me-1" aria-hidden="true"></i>IEMS</a>
        <div class="d-flex align-items-center gap-2">
            @include('partials.theme-toggle')
            <a href="{{ route('login') }}" class="btn btn-sm btn-primary"><i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Sign in</a>
        </div>
    </div>
</nav>

<main class="container py-4" id="main-content" tabindex="-1">
    <section class="school-hero p-4 p-lg-5 mb-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-2 text-center text-lg-start">
                @if ($school->logo_path)
                    <img src="{{ asset('storage/'.$school->logo_path) }}" alt="{{ $school->name }} logo" class="bg-white rounded-3 p-2 iems-logo-110">
                @else
                    <div class="d-inline-flex align-items-center justify-content-center bg-white rounded-3 iems-school-mark">{{ strtoupper(substr($school->name, 0, 1)) }}</div>
                @endif
            </div>
            <div class="col-lg-10">
                <h1 class="h3 mb-1">{{ $school->name }}</h1>
                <div class="mb-2 iems-opacity-85">{{ collect([$school->address, $school->city, $school->region])->filter()->implode(', ') ?: 'Ethiopia' }}</div>
                <div class="d-flex flex-wrap gap-3 small iems-opacity-85">
                    @if ($school->telephone)<span><i class="bi bi-telephone me-1" aria-hidden="true"></i>{{ $school->telephone }}</span>@endif
                    @if ($school->official_email)<span><i class="bi bi-envelope me-1" aria-hidden="true"></i>{{ $school->official_email }}</span>@endif
                    @if ($school->website)<span><i class="bi bi-globe me-1" aria-hidden="true"></i>{{ $school->website }}</span>@endif
                </div>
                <div class="d-flex gap-3 mt-3">
                    <span class="badge text-bg-light text-dark"><i class="bi bi-people me-1" aria-hidden="true"></i>{{ number_format($counts['students']) }} students</span>
                    <span class="badge text-bg-light text-dark"><i class="bi bi-person-badge me-1" aria-hidden="true"></i>{{ number_format($counts['teachers']) }} teachers</span>
                </div>
            </div>
        </div>
    </section>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-info-circle me-1" aria-hidden="true"></i> About the school</div>
                <div class="card-body">
                    <p class="mb-3">{{ $school->description ?: 'This school is part of the IEMS network. Contact the school office for admissions and programme information.' }}</p>
                    <div class="row g-3 small">
                        @if ($school->principal_name)<div class="col-md-6"><div class="text-muted">Principal</div><div class="fw-semibold">{{ $school->principal_name }}</div></div>@endif
                        <div class="col-md-6"><div class="text-muted">School code</div><div class="fw-semibold">{{ $school->code }}</div></div>
                    </div>
                </div>
            </div>

            @if ($announcements->isNotEmpty())
                <div class="card mb-4">
                    <div class="card-header"><i class="bi bi-megaphone me-1" aria-hidden="true"></i> Announcements</div>
                    <div class="list-group list-group-flush">
                        @foreach ($announcements as $announcement)
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between gap-2">
                                    <div class="fw-semibold">{{ $announcement->title }}</div>
                                    <small class="text-muted text-nowrap">{{ $announcement->publish_at?->format('d M Y') }}</small>
                                </div>
                                <div class="small text-muted mt-1 iems-pre-line">{{ $announcement->body }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-4">
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-journal-bookmark me-1" aria-hidden="true"></i> Public courses</div>
                <div class="list-group list-group-flush">
                    @forelse ($courses as $course)
                        <div class="list-group-item">
                            <div class="fw-semibold small">{{ $course->title }}</div>
                            <div class="small text-muted">{{ \Illuminate\Support\Str::limit($course->description ?? 'Course description not provided.', 100) }}</div>
                            <div class="small mt-1">{{ $course->is_free || (float) $course->price <= 0 ? 'Free' : number_format((float) $course->price, 2).' ETB' }}</div>
                        </div>
                    @empty
                        <div class="list-group-item small text-muted">No public courses are published.</div>
                    @endforelse
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h2 class="h6"><i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i> Community sign in</h2>
                    <p class="small text-muted">Students, parents, teachers and staff sign in to the IEMS portal with their school-issued account.</p>
                    <a href="{{ route('login') }}" class="btn btn-sm btn-primary w-100">Go to sign in</a>
                </div>
            </div>
        </div>
    </div>
</main>

<footer class="border-top bg-white py-3 mt-4">
    <div class="container small text-muted d-flex flex-wrap justify-content-between">
        <span>{{ $school->name }} · powered by IEMS</span>
        <a href="{{ route('public.home') }}" class="text-decoration-none">All schools</a>
    </div>
</footer>
<script src="{{ asset('assets/app.js') }}"></script>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
