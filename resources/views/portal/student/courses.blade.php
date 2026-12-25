@extends('layouts.app')

@section('title', 'My courses')
@section('header', 'My courses')
@section('subtitle', 'Your LMS enrolments, progress and LMS access status.')

@section('actions')
    <a href="{{ route('lms.courses.index') }}" class="btn btn-sm btn-primary"><i class="bi bi-collection-play me-1" aria-hidden="true"></i>Browse courses</a>
    <a href="{{ route('portal.student.results') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>My results</a>
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-collection-play" aria-hidden="true"></i></div><div><div class="stat-value">{{ $enrollments->count() }}</div><div class="stat-label">Enrolled courses</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $enrollments->where('status', 'completed')->count() }}</div><div class="stat-label">Completed</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon {{ $hasPaidLmsFee ? 'green' : 'amber' }}"><i class="bi bi-shield-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $hasPaidLmsFee ? 'Active' : 'Locked' }}</div><div class="stat-label">Paid-course access</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-cash-coin" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($lmsFee, 2) }}</div><div class="stat-label">LMS access fee (ETB)</div></div></div></div>
</div>

@if (! $hasPaidLmsFee && ! ($feeStatus['exempt'] ?? false))
    <div class="alert alert-warning small">
        <i class="bi bi-lock me-1" aria-hidden="true"></i>
        Paid-course access is limited until your {{ $feeStatus['state'] ?? 'fee' }} status clears. Free courses and compulsory school-provided materials are always available. @if (($feeStatus['grace_until'] ?? null)) Grace period ends {{ \Illuminate\Support\Carbon::parse($feeStatus['grace_until'])->format('d M Y') }}. @endif
        @if ($outstandingLmsInvoice)
            <div class="mt-2"><a href="{{ route('portal.student.invoices.show', $outstandingLmsInvoice) }}" class="btn btn-sm btn-outline-primary">Open LMS invoice {{ $outstandingLmsInvoice->invoice_number }}</a></div>
        @endif
    </div>
@endif

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-journal-bookmark me-1" aria-hidden="true"></i> My enrolments</span>
        <span class="badge-soft blue">{{ $enrollments->count() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Course</th><th scope="col">Instructor</th><th scope="col" class="text-end">Lessons</th><th scope="col">Enrolled</th><th scope="col">Status</th><th scope="col" class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($enrollments as $enrollment)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $enrollment->course?->title ?? 'Removed course' }}</div>
                            <small class="text-muted">{{ $enrollment->course?->code }}{{ $enrollment->course?->category ? ' · '.$enrollment->course->category->title : '' }}</small>
                        </td>
                        <td class="small">{{ $enrollment->course?->instructor?->fullName() ?? '—' }}</td>
                        <td class="text-end">{{ $enrollment->course?->lessons?->count() ?? 0 }}</td>
                        <td class="small">{{ $enrollment->enrolled_at?->format('d M Y') ?? '—' }}</td>
                        <td><span class="badge-soft {{ $enrollment->status === 'completed' ? 'green' : ($enrollment->status === 'active' ? 'blue' : 'gray') }}">{{ ucfirst($enrollment->status) }}</span></td>
                        <td class="text-end">
                            @if ($enrollment->course)
                                <a href="{{ route('lms.courses.learn', $enrollment->course) }}" class="btn btn-sm btn-outline-primary">Open</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-collection-play" aria-hidden="true"></i>You have not enrolled in any course yet. Browse the catalogue to get started.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
