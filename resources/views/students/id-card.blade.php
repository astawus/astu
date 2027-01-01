@extends('layouts.app')

@section('title', 'Student ID card')
@section('header', 'Student ID card')
@section('subtitle', $student->fullName().' · '.$student->student_number)

@section('actions')
    <a href="{{ route('students.id-card.pdf', $student) }}" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Download PDF</a>
    <button class="btn btn-sm btn-outline-primary" data-print><i class="bi bi-printer me-1" aria-hidden="true"></i>Print</button>
    <a href="{{ route('students.show', $student) }}" class="btn btn-sm btn-outline-secondary">Back</a>
@endsection

@section('content')
<div class="mx-auto iems-maxw-520">
    <div class="card overflow-hidden">
        <div class="iems-id-head">
            <div class="d-flex align-items-center gap-3">
                @if ($student->school?->logo_path)
                    <img class="iems-id-logo-44" src="{{ asset('storage/'.$student->school->logo_path) }}" alt="School logo">
                @else
                    <div class="sidebar-brand p-0 border-0"><div class="logo">IE</div></div>
                @endif
                <div>
                    <div class="fw-bold iems-fs-105">{{ $student->school?->name }}</div>
                    <small class="iems-opacity-80">Student identification card</small>
                </div>
            </div>
        </div>
        <div class="card-body d-flex gap-3">
            @if ($student->photo_path)
                <img class="iems-id-photo" src="{{ route('students.photo', $student) }}" alt="Photo">
            @else
                <div class="d-grid place-items-center bg-light text-muted iems-id-photo-placeholder">
                    <i class="bi bi-person" aria-hidden="true"></i>
                </div>
            @endif
            <div class="small flex-grow-1">
                <div class="fs-5 fw-bold mb-1">{{ $student->fullName() }}</div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Student ID</span><strong>{{ $student->student_number }}</strong></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Grade</span><span>{{ $student->activeEnrollment?->gradeLevel?->name ?? '—' }} {{ $student->activeEnrollment?->section?->name }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Gender</span><span>{{ ucfirst($student->gender) }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Date of birth</span><span>{{ $student->date_of_birth?->format('d M Y') ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Status</span><span class="badge-soft {{ $student->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($student->status) }}</span></div>
            </div>
        </div>
        <div class="card-footer small text-muted d-flex justify-content-between">
            <span>{{ $student->school?->telephone }}</span>
            <span>Issued {{ now()->format('d M Y') }}</span>
        </div>
    </div>
    <p class="text-center text-muted small mt-3">This card remains school property. Report loss to the registrar.</p>
</div>
@endsection
