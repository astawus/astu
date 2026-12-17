@extends('layouts.app')

@section('title', 'My dashboard')
@section('header', 'Hello, '.$student->first_name)
@section('subtitle', ($student->activeEnrollment?->gradeLevel?->name ?? 'No grade').' · '.($student->activeEnrollment?->section?->name ? 'Section '.$student->activeEnrollment->section->name : 'No section').' · '.$student->student_number)

@section('actions')
    <a href="{{ route('lms.courses.index') }}" class="btn btn-sm btn-primary"><i class="bi bi-collection-play me-1"></i>Browse courses</a>
    <a href="{{ route('portal.student.results') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1"></i>My results</a>
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-calendar-check"></i></div>
            <div>
                <div class="stat-value">{{ $attendanceRate !== null ? $attendanceRate.'%' : '—' }}</div>
                <div class="stat-label">Attendance</div>
                <small class="text-muted">{{ $present }} of {{ $total }} records</small>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-collection-play"></i></div>
            <div><div class="stat-value">{{ $courses->count() }}</div><div class="stat-label">Enrolled courses</div></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon purple"><i class="bi bi-journal-text"></i></div>
            <div><div class="stat-value">{{ $results->count() }}</div><div class="stat-label">Recent published marks</div></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon {{ $balance > 0 ? 'red' : 'green' }}"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="stat-value">{{ number_format((float) $balance, 2) }}</div>
                <div class="stat-label">Outstanding fees (ETB)</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-collection-play me-1"></i> My courses</span>
                <a href="{{ route('portal.student.courses') }}" class="btn btn-sm btn-outline-secondary">All courses</a>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($courses as $enrollment)
                    <a href="{{ route('lms.courses.learn', $enrollment->course) }}" class="list-group-item list-group-item-action">
                        <div class="d-flex justify-content-between">
                            <span class="fw-semibold">{{ $enrollment->course?->title }}</span>
                            <span class="badge-soft {{ $enrollment->status === 'completed' ? 'green' : 'blue' }}">{{ ucfirst($enrollment->status) }}</span>
                        </div>
                        <small class="text-muted">{{ $enrollment->course?->code }} · {{ ucfirst($enrollment->course?->course_type ?? '') }}</small>
                    </a>
                @empty
                    <div class="list-group-item"><div class="empty-state"><i class="bi bi-collection"></i>You are not enrolled in any course yet.</div></div>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-receipt me-1"></i> Recent invoices</div>
            <div class="list-group list-group-flush">
                @forelse ($invoices->take(5) as $invoice)
                    <div class="list-group-item d-flex justify-content-between">
                        <div>
                            <div class="fw-semibold small">{{ $invoice->description }}</div>
                            <small class="text-muted">{{ $invoice->invoice_number }}</small>
                        </div>
                        <div class="text-end">
                            <div class="small fw-semibold">{{ number_format((float) $invoice->balance, 2) }} ETB</div>
                            <span class="badge-soft {{ $invoice->status === 'paid' ? 'green' : ($invoice->status === 'partial' ? 'amber' : 'red') }}">{{ ucfirst($invoice->status) }}</span>
                        </div>
                    </div>
                @empty
                    <div class="list-group-item"><div class="empty-state"><i class="bi bi-receipt"></i>No invoices issued.</div></div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><i class="bi bi-journal-text me-1"></i> Recent published results</div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Subject</th><th>Exam</th><th class="text-end">Marks</th></tr></thead>
                    <tbody>
                        @forelse ($results as $mark)
                            <tr>
                                <td>{{ $mark->exam?->subject?->name }}</td>
                                <td>
                                    <div class="small">{{ $mark->exam?->title }}</div>
                                    <small class="text-muted">{{ $mark->exam?->exam_date?->format('d M Y') }}</small>
                                </td>
                                <td class="text-end">
                                    @if ($mark->is_absent)
                                        <span class="badge-soft red">Absent</span>
                                    @else
                                        <strong>{{ (float) $mark->marks_obtained }}</strong>
                                        <span class="text-muted">/ {{ (float) $mark->exam?->max_marks }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3"><div class="empty-state"><i class="bi bi-clipboard-x"></i>No published results yet.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
