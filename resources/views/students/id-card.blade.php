@extends('layouts.app')

@section('title', 'Student ID card')
@section('header', 'Student ID card')
@section('subtitle', $student->fullName().' · '.$student->student_number)

@section('actions')
    <button class="btn btn-sm btn-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
    <a href="{{ route('students.show', $student) }}" class="btn btn-sm btn-outline-secondary">Back</a>
@endsection

@section('content')
<div class="mx-auto" style="max-width:520px">
    <div class="card overflow-hidden">
        <div style="background:linear-gradient(135deg,#0f2b46,#2f6fed);color:#fff;padding:1rem 1.25rem">
            <div class="d-flex align-items-center gap-3">
                @if ($student->school?->logo_path)
                    <img src="{{ asset('storage/'.$student->school->logo_path) }}" alt="School logo" style="width:44px;height:44px;object-fit:contain;background:#fff;border-radius:8px;padding:3px">
                @else
                    <div class="sidebar-brand p-0 border-0"><div class="logo">IE</div></div>
                @endif
                <div>
                    <div class="fw-bold" style="font-size:1.05rem">{{ $student->school?->name }}</div>
                    <small style="opacity:.8">Student identification card</small>
                </div>
            </div>
        </div>
        <div class="card-body d-flex gap-3">
            @if ($student->photo_path)
                <img src="{{ route('students.photo', $student) }}" alt="Photo" style="width:110px;height:130px;object-fit:cover;border-radius:8px;border:1px solid #e3e8f0">
            @else
                <div class="d-grid place-items-center bg-light text-muted" style="width:110px;height:130px;border-radius:8px;border:1px solid #e3e8f0;place-items:center;font-size:2.5rem">
                    <i class="bi bi-person"></i>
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
