@extends('layouts.app')

@section('title', 'Course certificate - '.$certificate->certificate_number)
@section('header', 'Course completion certificate')
@section('subtitle', $certificate->certificate_number)

@section('actions')
    @if ($certificate->course && $certificate->course->status !== 'draft')
        <a href="{{ route('lms.courses.show', $certificate->course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Course overview</a>
    @endif
    <button type="button" class="btn btn-sm btn-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
@endsection

@section('content')
<div class="card border-0 shadow-sm mx-auto" style="max-width:820px">
    <div class="card-body p-5 text-center" style="border:2px solid var(--iems-navy); border-radius:.75rem">
        <div class="text-uppercase small fw-bold text-muted mb-2">{{ $certificate->school?->name ?? 'IEMS' }}</div>
        <h2 class="fw-bold mb-1" style="color:var(--iems-navy)">Certificate of Course Completion</h2>
        <p class="text-muted mb-4">This certificate is issued to</p>
        <div class="display-6 fw-bold mb-3">{{ $certificate->student?->fullName() ?? 'Student' }}</div>
        <p class="text-muted mb-1">Student number: <strong>{{ $certificate->student?->student_number ?? '-' }}</strong></p>
        <p class="mb-4">for successfully completing all published lessons of</p>
        <div class="h4 fw-semibold mb-1">{{ $certificate->course?->title ?? 'Course' }}</div>
        <div class="small text-muted mb-4">{{ $certificate->course?->code }} @if ($certificate->student?->activeEnrollment?->gradeLevel) - {{ $certificate->student->activeEnrollment->gradeLevel->name }} @endif</div>

        <div class="row g-3 justify-content-center small mb-4">
            <div class="col-md-4 text-start">
                <div class="text-muted">Certificate number</div>
                <code>{{ $certificate->certificate_number }}</code>
            </div>
            <div class="col-md-4 text-start">
                <div class="text-muted">Verification code</div>
                <code>{{ $certificate->verification_code }}</code>
            </div>
            <div class="col-md-4 text-start">
                <div class="text-muted">Issued on</div>
                <div class="fw-semibold">{{ $certificate->issued_at?->format('d M Y') ?? '-' }}</div>
            </div>
        </div>

        <div class="small text-muted">
            Verify this certificate publicly at
            <a href="{{ route('public.verify', $certificate->certificate_number) }}">{{ route('public.verify', $certificate->certificate_number) }}</a>
        </div>
    </div>
</div>

<div class="alert alert-light border small mt-3 mx-auto" style="max-width:820px">
    <i class="bi bi-info-circle me-1"></i>
    This certificate is issued automatically when a student completes every published lesson in the course. Public verification confirms the record exists in the school's system; it does not replace a signed original.
</div>
@endsection

@push('styles')
<style>
    @media print {
        .sidebar, .topbar, .page-title, .page-subtitle, .no-print, .alert { display: none !important; }
        .page-content { padding: 0 !important; }
    }
</style>
@endpush
