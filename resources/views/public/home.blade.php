<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>IEMS · Integrated Education Management System</title>
    <link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/app.css') }}" rel="stylesheet">
    <style>
        body { background: linear-gradient(180deg, #f7f9fc 0%, #ffffff 40%); }
        .hero { background: radial-gradient(circle at top right, rgba(47,111,237,.15), transparent 55%), linear-gradient(135deg, #0f2b46 0%, #133a5e 60%, #0f2b46 100%); color: #fff; border-radius: 24px; }
        .hero .display-5 { font-weight: 700; letter-spacing: -.02em; }
        .school-card { transition: transform .15s ease, box-shadow .15s ease; }
        .school-card:hover { transform: translateY(-3px); box-shadow: 0 12px 30px rgba(15,43,70,.12) !important; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg bg-white border-bottom sticky-top">
    <div class="container py-2">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="{{ route('public.home') }}">
            <span class="d-inline-flex align-items-center justify-content-center rounded-3 text-white" style="width:36px;height:36px;background:#0f2b46"><i class="bi bi-mortarboard-fill"></i></span>
            <span style="color:#0f2b46">IEMS</span>
        </a>
        <div class="d-flex gap-2">
            <a href="#schools" class="btn btn-sm btn-outline-secondary d-none d-md-inline-flex">Schools</a>
            <a href="{{ route('login') }}" class="btn btn-sm btn-primary"><i class="bi bi-box-arrow-in-right me-1"></i>Sign in</a>
        </div>
    </div>
</nav>

<main class="container py-4 py-lg-5">
    <section class="hero p-4 p-lg-5 mb-5">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <span class="badge rounded-pill text-bg-light text-dark mb-3">School management · Learning · Analytics</span>
                <h1 class="display-5 mb-3">One connected platform for every school community.</h1>
                <p class="lead mb-4" style="opacity:.85">Admissions, attendance, SMS absence alerts, examinations, report cards, finance, LMS courses and monitoring analytics — with one authoritative student identity across the whole system.</p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="#schools" class="btn btn-light"><i class="bi bi-buildings me-1"></i>Explore schools</a>
                    <a href="{{ route('login') }}" class="btn btn-outline-light"><i class="bi bi-shield-lock me-1"></i>Portal sign in</a>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="row g-3 text-center">
                    <div class="col-4"><div class="bg-white bg-opacity-10 rounded-3 p-3"><div class="fs-4 fw-bold">{{ $totals['schools'] }}</div><div class="small" style="opacity:.8">Schools</div></div></div>
                    <div class="col-4"><div class="bg-white bg-opacity-10 rounded-3 p-3"><div class="fs-4 fw-bold">{{ number_format($totals['students']) }}</div><div class="small" style="opacity:.8">Students</div></div></div>
                    <div class="col-4"><div class="bg-white bg-opacity-10 rounded-3 p-3"><div class="fs-4 fw-bold">{{ number_format($totals['teachers']) }}</div><div class="small" style="opacity:.8">Teachers</div></div></div>
                </div>
            </div>
        </div>
    </section>

    <section class="mb-5">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
                <h2 class="h4 mb-1">Our schools</h2>
                <p class="text-muted mb-0">Active schools published on this platform.</p>
            </div>
            <span class="badge-soft blue">{{ $schools->count() }} school(s)</span>
        </div>
        <div class="row g-4" id="schools">
            @forelse ($schools as $school)
                <div class="col-md-6 col-xl-4">
                    <div class="card h-100 school-card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                @if ($school->logo_path)
                                    <img src="{{ asset('storage/'.$school->logo_path) }}" alt="{{ $school->name }} logo" style="width:48px;height:48px;object-fit:contain" class="rounded">
                                @else
                                    <div class="avatar-circle">{{ strtoupper(substr($school->name, 0, 1)) }}</div>
                                @endif
                                <div>
                                    <h6 class="mb-0">{{ $school->name }}</h6>
                                    <div class="small text-muted">{{ collect([$school->city, $school->region])->filter()->implode(', ') ?: 'Ethiopia' }}</div>
                                </div>
                            </div>
                            <p class="small text-muted">{{ \Illuminate\Support\Str::limit($school->description ?? 'A school on the IEMS platform.', 140) }}</p>
                            <div class="d-flex gap-3 small text-muted mb-3">
                                <span><i class="bi bi-people me-1"></i>{{ number_format($school->students_count) }} students</span>
                                <span><i class="bi bi-person-badge me-1"></i>{{ number_format($school->teachers_count) }} teachers</span>
                            </div>
                            <a href="{{ route('public.school', $school) }}" class="btn btn-sm btn-outline-primary w-100">Visit school page</a>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12"><div class="empty-state bg-white rounded-3 border"><i class="bi bi-buildings"></i>No active schools are published yet.</div></div>
            @endforelse
        </div>
    </section>

    @if ($announcements->isNotEmpty())
        <section class="mb-5">
            <h2 class="h4 mb-3">Latest public announcements</h2>
            <div class="row g-3">
                @foreach ($announcements as $announcement)
                    <div class="col-md-6">
                        <div class="card h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between gap-2 mb-2">
                                    <span class="badge-soft blue">{{ $announcement->school?->name }}</span>
                                    <small class="text-muted">{{ $announcement->publish_at?->format('d M Y') }}</small>
                                </div>
                                <h6>{{ $announcement->title }}</h6>
                                <p class="small text-muted mb-0">{{ \Illuminate\Support\Str::limit($announcement->body, 180) }}</p>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <section class="mb-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h5 class="mb-1">Verify a certificate</h5>
                    <p class="small text-muted mb-0">Every issued certificate has a verification number that can be checked publicly.</p>
                </div>
                <form method="GET" action="{{ route('public.home') }}" class="d-flex gap-2" onsubmit="event.preventDefault(); window.location='{{ url('/verify') }}/' + encodeURIComponent(this.number.value);">
                    <input name="number" class="form-control form-control-sm" placeholder="Verification number" required style="min-width:220px">
                    <button class="btn btn-sm btn-primary">Verify</button>
                </form>
            </div>
        </div>
    </section>
</main>

<footer class="border-top bg-white py-4 mt-5">
    <div class="container d-flex flex-wrap justify-content-between gap-2 small text-muted">
        <span>© {{ now()->year }} IEMS — Integrated Education Management System</span>
        <span>School management · Learning management · Monitoring & evaluation</span>
    </div>
</footer>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
