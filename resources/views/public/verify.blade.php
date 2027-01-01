<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.theme-init')
    <title>Certificate verification - IEMS</title>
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
            <a href="{{ route('login') }}" class="btn btn-sm btn-outline-primary">Sign in</a>
        </div>
    </div>
</nav>

<main class="container py-5 iems-maxw-760" id="main-content" tabindex="-1">
    <div class="text-center mb-4">
        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3 {{ $valid ? 'bg-success' : 'bg-danger' }} bg-opacity-10 iems-icon-74">
            <i class="bi {{ $valid ? 'bi-patch-check' : 'bi-x-octagon' }} fs-1 {{ $valid ? 'text-success' : 'text-danger' }}" aria-hidden="true"></i>
        </div>
        <h1 class="h3">{{ $valid ? 'Certificate verified' : 'Certificate not found' }}</h1>
        <p class="text-muted">Verification number: <code>{{ $number }}</code></p>
    </div>

    @if ($certificate)
        @php
            $latestReissue = $certificate->reissues->first();
            $origin = $certificate->originReissue;
            $meta = is_array($certificate->meta) ? $certificate->meta : [];
        @endphp
        @if ($latestReissue)
            <div class="alert alert-warning small">
                <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                This certificate was reissued{{ $latestReissue->reissued_at ? ' on '.$latestReissue->reissued_at->format('d M Y') : '' }}.
                @if ($latestReissue->replacement)
                    The replacement verification number is <code>{{ $latestReissue->replacement->verification_number }}</code>.
                @endif
            </div>
        @endif
        @if ($origin)
            <div class="alert alert-info small">
                <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>
                This is a replacement certificate for <code>{{ $origin->certificate?->verification_number ?? '-' }}</code>,
                reissued on {{ $origin->reissued_at?->format('d M Y') ?? '-' }}.
            </div>
        @endif
        <div class="card mb-4">
            <div class="card-body">
                <div class="row g-3 small">
                    <div class="col-md-6"><div class="text-muted">Certificate</div><div class="fw-semibold">{{ $certificate->title }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Type</div><div class="fw-semibold text-capitalize">{{ str_replace('_', ' ', $certificate->type) }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Student</div><div class="fw-semibold">{{ $certificate->student?->fullName() ?? '-' }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Student number</div><div class="fw-semibold">{{ $certificate->student?->student_number ?? '-' }}</div></div>
                    <div class="col-md-6"><div class="text-muted">School</div><div class="fw-semibold">{{ $certificate->school?->name ?? '-' }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Academic year</div><div class="fw-semibold">{{ data_get($meta, 'academic_year_name') ?? $certificate->academicYear?->name ?? '-' }}</div></div>
                    @if ($certificate->type === 'promotion' && data_get($certificate->meta, 'to_grade_name'))
                        <div class="col-md-6"><div class="text-muted">Promoted from / to</div><div class="fw-semibold">{{ data_get($certificate->meta, 'from_grade_name', '-') }} &rarr; {{ data_get($certificate->meta, 'to_grade_name') }}</div></div>
                        <div class="col-md-6"><div class="text-muted">Average (/100)</div><div class="fw-semibold">{{ data_get($certificate->meta, 'average') !== null ? number_format((float) data_get($certificate->meta, 'average'), 2) : '-' }}</div></div>
                    @endif
                    @if (data_get($meta, 'grade_name'))
                        <div class="col-md-6"><div class="text-muted">Grade / section</div><div class="fw-semibold">{{ $meta['grade_name'] }}{{ data_get($meta, 'section_name') ? ' ('.$meta['section_name'].')' : '' }}</div></div>
                    @endif
                    @if (data_get($meta, 'admission_date'))
                        <div class="col-md-6"><div class="text-muted">Admission date</div><div class="fw-semibold">{{ \Illuminate\Support\Carbon::parse($meta['admission_date'])->format('d M Y') }}</div></div>
                    @endif
                    @if (data_get($meta, 'enrolled_on'))
                        <div class="col-md-6"><div class="text-muted">Enrolled on</div><div class="fw-semibold">{{ \Illuminate\Support\Carbon::parse($meta['enrolled_on'])->format('d M Y') }}</div></div>
                    @endif
                    <div class="col-md-6"><div class="text-muted">Issued on</div><div class="fw-semibold">{{ $certificate->issued_at?->format('d M Y') ?? '-' }}</div></div>
                    <div class="col-md-6">
                        <div class="text-muted">Record status</div>
                        @if ($latestReissue)
                            <span class="badge-soft amber">Reissued</span>
                        @elseif ($origin)
                            <span class="badge-soft blue">Replacement certificate</span>
                        @else
                            <span class="badge-soft green">Issued and recorded</span>
                        @endif
                    </div>
                </div>
                @if (data_get($certificate->meta, 'remarks'))
                    <hr><div class="small"><span class="text-muted">Remarks:</span> {{ data_get($certificate->meta, 'remarks') }}</div>
                @endif
            </div>
        </div>
        <div class="alert alert-light border small">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>This page confirms that the certificate number exists in the issuing school's records, including its replacement history where applicable. It does not replace the signed and stamped original certificate. If the details above do not match the document you hold, contact the school.
        </div>
    @elseif ($courseCertificate)
        <div class="card mb-4">
            <div class="card-body">
                <div class="row g-3 small">
                    <div class="col-md-6"><div class="text-muted">Certificate</div><div class="fw-semibold">Course completion certificate</div></div>
                    <div class="col-md-6"><div class="text-muted">Certificate number</div><div class="fw-semibold"><code>{{ $courseCertificate->certificate_number }}</code></div></div>
                    <div class="col-md-6"><div class="text-muted">Student</div><div class="fw-semibold">{{ $courseCertificate->student?->fullName() ?? '-' }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Student number</div><div class="fw-semibold">{{ $courseCertificate->student?->student_number ?? '-' }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Course</div><div class="fw-semibold">{{ $courseCertificate->course?->title ?? '-' }}</div></div>
                    <div class="col-md-6"><div class="text-muted">School</div><div class="fw-semibold">{{ $courseCertificate->school?->name ?? '-' }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Issued on</div><div class="fw-semibold">{{ $courseCertificate->issued_at?->format('d M Y') ?? '-' }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Record status</div><span class="badge-soft green">Issued and recorded</span></div>
                </div>
            </div>
        </div>
        <div class="alert alert-light border small">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>This page confirms that the course-completion certificate record exists in the issuing school's system. It does not replace a signed original document. If the details above do not match the document you hold, contact the school.
        </div>
    @else
        <div class="alert alert-danger" role="alert" aria-atomic="true">
            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>No certificate matches this verification number. Check the number carefully or contact the issuing school.
        </div>
    @endif

    <div class="text-center">
        <a href="{{ route('public.home') }}" class="btn btn-outline-secondary btn-sm">Back to public site</a>
    </div>
</main>
<script src="{{ asset('assets/app.js') }}"></script>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
