@extends('layouts.app')

@section('title', $certificate->title)
@section('header', 'Certificate')
@section('subtitle', $certificate->verification_number.' · '.$certificate->student?->fullName())

@section('actions')
    <button class="btn btn-sm btn-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print certificate</button>
    <a href="{{ route('certificates.index') }}" class="btn btn-sm btn-outline-secondary">Back</a>
@endsection

@section('content')
<div class="mx-auto" style="max-width:820px">
    <div class="card">
        <div class="card-body p-5 text-center" style="border:8px double #0f2b46;border-radius:12px">
            <div class="mb-3">
                @if ($certificate->school?->logo_path)
                    <img src="{{ asset('storage/'.$certificate->school->logo_path) }}" alt="School logo" style="height:64px;object-fit:contain">
                @endif
                <h3 class="mt-2 mb-0" style="color:#0f2b46">{{ $certificate->school?->name }}</h3>
                <div class="small text-muted">{{ collect([$certificate->school?->address, $certificate->school?->city])->filter()->implode(', ') }}</div>
            </div>
            <div class="text-uppercase small fw-bold mb-2" style="letter-spacing:.18em;color:#2f6fed">{{ $certificate->title }}</div>
            <p class="text-muted mb-1">This is to certify that</p>
            <h2 class="mb-2" style="color:#0f2b46">{{ $certificate->student?->fullName() }}</h2>
            <p class="text-muted mb-1">Student number <strong>{{ $certificate->student?->student_number }}</strong></p>
            @if ($certificate->student?->activeEnrollment?->gradeLevel)
                <p class="text-muted mb-1">Grade: <strong>{{ $certificate->student->activeEnrollment->gradeLevel->name }}</strong></p>
            @endif
            @if ($certificate->academicYear)
                <p class="text-muted mb-1">Academic year: <strong>{{ $certificate->academicYear->name }}</strong></p>
            @endif
            <p class="mt-3 mb-4">
                has satisfactorily fulfilled the requirements for the award of this certificate
                @if (data_get($certificate->meta, 'remarks'))
                    <br><em class="text-muted">“{{ data_get($certificate->meta, 'remarks') }}”</em>
                @endif
            </p>
            <div class="row g-4 mt-4 small text-start">
                <div class="col-6">
                    <div class="border-top pt-2 text-muted">Issued on {{ $certificate->issued_at?->format('d M Y') }}</div>
                </div>
                <div class="col-6">
                    <div class="border-top pt-2 text-muted text-end">Issued by {{ data_get($certificate->meta, 'issued_by_name', 'School administration') }}</div>
                </div>
            </div>
            <div class="mt-4 pt-3 border-top">
                <div class="small text-muted mb-1">Public verification number</div>
                <code class="fs-6">{{ $certificate->verification_number }}</code>
                <div class="small mt-2">
                    <a href="{{ route('public.verify', $certificate->verification_number) }}" target="_blank">Verify online</a>
                </div>
            </div>
        </div>
    </div>
    <p class="text-center text-muted small mt-3">Anyone can verify this certificate using the verification number at the public verification page.</p>
</div>
@endsection
