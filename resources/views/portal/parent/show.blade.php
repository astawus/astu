@extends('layouts.app')

@section('title', $student->fullName())
@section('header', $student->fullName())
@section('subtitle', ($student->school?->name ?? 'School').' · '.($student->activeEnrollment?->gradeLevel?->name ?? 'No grade').' '.($student->activeEnrollment?->section?->name ?? '').' · '.$student->student_number)

@section('actions')
    <a href="{{ route('portal.parent.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>My children</a>
    <a href="{{ route('portal.parent.results', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Results</a>
    <a href="{{ route('portal.parent.attendance', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Attendance</a>
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['average'] !== null ? number_format($summary['average'], 2).'%' : '—' }}</div><div class="stat-label">Average — {{ $year?->name ?? 'no year' }}</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-award" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['grade']['grade'] ?? '—' }}</div><div class="stat-label">{{ $summary['grade']['remark'] ?? 'No grade' }}</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-calendar-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $attendanceRate !== null ? $attendanceRate.'%' : '—' }}</div><div class="stat-label">Attendance rate</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-cash-coin" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($outstanding, 2) }}</div><div class="stat-label">Outstanding fees (ETB)</div></div></div></div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i> Results summary</span>
                <span class="badge-soft blue">{{ count($summary['rows']) }} subject(s)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Subject</th><th scope="col" class="text-end">Obtained</th><th scope="col" class="text-end">Maximum</th><th scope="col" class="text-end">%</th><th scope="col">Grade</th></tr></thead>
                    <tbody>
                        @forelse ($summary['rows'] as $row)
                            <tr>
                                <td>{{ $row['subject_name'] }}</td>
                                <td class="text-end">{{ number_format($row['obtained'], 2) }}</td>
                                <td class="text-end">{{ number_format($row['maximum'], 2) }}</td>
                                <td class="text-end fw-semibold">{{ $row['percentage'] !== null ? number_format($row['percentage'], 2).'%' : '—' }}</td>
                                <td>{{ $row['grade']['grade'] ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty-state"><i class="bi bi-clipboard-x" aria-hidden="true"></i>No published results yet.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-receipt me-1" aria-hidden="true"></i> Invoices</span>
                <span class="badge-soft red">{{ number_format($outstanding, 2) }} ETB outstanding</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Invoice</th><th scope="col">Category</th><th scope="col" class="text-end">Amount</th><th scope="col" class="text-end">Balance</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @forelse ($invoices as $invoice)
                            <tr>
                                <td><a href="{{ route('portal.parent.invoices.show', [$student, $invoice]) }}"><code>{{ $invoice->invoice_number }}</code></a><div class="small text-muted">{{ $invoice->description }}</div></td>
                                <td class="small text-capitalize">{{ str_replace('_', ' ', $invoice->category) }}</td>
                                <td class="text-end">{{ number_format((float) $invoice->amount, 2) }}</td>
                                <td class="text-end {{ (float) $invoice->balance > 0 ? 'text-danger' : 'text-success' }}">{{ number_format((float) $invoice->balance, 2) }}</td>
                                <td><span class="badge-soft {{ ['paid' => 'green', 'partial' => 'amber', 'unpaid' => 'red'][$invoice->status] ?? 'gray' }}">{{ ucfirst($invoice->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty-state"><i class="bi bi-receipt" aria-hidden="true"></i>No invoices recorded.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-body small text-muted border-top">Payments are recorded and verified by the school finance office. Contact the school with your payment reference if an invoice is not updated.</div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-person me-1" aria-hidden="true"></i> Student profile</div>
            <div class="card-body small">
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Student number</span><span class="fw-semibold">{{ $student->student_number }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Status</span><span class="badge-soft {{ $student->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($student->status) }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Gender</span><span>{{ ucfirst($student->gender) }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Age</span><span>{{ $student->age() ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Term</span><span>{{ $term?->name ?? '—' }}</span></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-collection-play me-1" aria-hidden="true"></i> LMS courses</span>
                <span class="badge-soft blue">{{ $courses->count() }}</span>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($courses as $enrollment)
                    <div class="list-group-item">
                        <div class="fw-semibold small">{{ $enrollment->course?->title ?? 'Removed course' }}</div>
                        <div class="small text-muted">{{ ucfirst($enrollment->status) }}{{ $enrollment->enrolled_at ? ' · enrolled '.$enrollment->enrolled_at->format('d M Y') : '' }}</div>
                    </div>
                @empty
                    <div class="list-group-item small text-muted">No LMS enrolments.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
