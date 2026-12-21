@extends('layouts.app')

@section('title', 'Library circulation')
@section('header', 'Library circulation')
@section('subtitle', 'Issue available copies, renew or return loans and invoice late fines for finance verification.')

@section('actions')
    <a href="{{ route('library.catalogue.manage') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-gear me-1" aria-hidden="true"></i>Manage catalogue</a>
    <a href="{{ route('library.catalogue.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-journal-bookmark me-1" aria-hidden="true"></i>Catalogue</a>
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-arrow-left-right" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['active'] }}</div><div class="stat-label">Active loans</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['overdue'] }}</div><div class="stat-label">Overdue loans</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['available'] }}</div><div class="stat-label">Available copies</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-upc-scan" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['total'] }}</div><div class="stat-label">Total copies</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i> Issue a copy</div>
    <div class="card-body">
        <form method="POST" action="{{ route('library.circulation.issue') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-4">
                <label class="form-label">Student *</label>
                <select name="student_id" class="form-select form-select-sm" required aria-label="Student">
                    <option value="">Select active student</option>
                    @foreach ($students as $student)
                        <option value="{{ $student->id }}" @selected(old('student_id') == $student->id)>{{ $student->fullName() }} ({{ $student->student_number }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Barcode or QR payload *</label>
                <input name="copy_code" value="{{ old('copy_code') }}" class="form-control form-control-sm" required maxlength="100" placeholder="Scan or type library barcode / IEMS:CP:ID" aria-label="Barcode or QR payload">
            </div>
            <div class="col-md-2">
                <label class="form-label">Notes</label>
                <input name="notes" value="{{ old('notes') }}" class="form-control form-control-sm" maxlength="500" aria-label="Notes">
            </div>
            <div class="col-md-2 d-grid">
                <button class="btn btn-sm btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Issue copy</button>
            </div>
            <div class="col-12">
                <div class="alert alert-light border small mb-0">
                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i> Only available copies can be issued, and a student cannot borrow two copies of the same title at once. Late returns or lost copies create an <strong>unpaid library fine invoice</strong> (including any replacement fee); titles with daily accrual are updated by the scheduled accrual command, and a finance officer must verify payment before the balance changes.
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-journal-arrow-up me-1" aria-hidden="true"></i> Active loans</span>
        <span class="badge-soft blue">{{ $activeLoans->count() }} loan(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Title</th><th scope="col">Barcode</th><th scope="col">Student</th><th scope="col">Borrowed</th><th scope="col">Due</th><th scope="col">Renewals</th><th scope="col">Status</th><th scope="col" class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($activeLoans as $loan)
                    <tr>
                        <td class="small fw-semibold">{{ $loan->copy?->title?->title ?? 'Unknown title' }}</td>
                        <td class="small"><code>{{ $loan->copy?->barcode }}</code></td>
                        <td class="small">{{ $loan->student?->fullName() }}<div class="text-muted">{{ $loan->student?->student_number }}</div></td>
                        <td class="small">{{ $loan->borrowed_at?->format('d M Y') }}</td>
                        <td class="small">{{ $loan->due_date?->format('d M Y') }}</td>
                        <td class="small">{{ $loan->renewal_count }} / {{ $loan->copy?->title?->max_renews ?? 0 }}</td>
                        <td>
                            @if ($loan->isOverdue())
                                <span class="badge-soft red">Overdue {{ $loan->daysOverdue() }} day(s) - est. fine {{ number_format($loan->estimatedFine(), 2) }} ETB</span>
                                @if ($loan->copy?->title?->accrue_fines_daily)
                                    <div class="small text-muted mt-1">Daily accrual: {{ $loan->accrued_fine_days }} day(s), {{ number_format((float) $loan->fine_amount, 2) }} ETB invoiced</div>
                                @endif
                            @else
                                <span class="badge-soft green">On loan</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="d-flex justify-content-end gap-2">
                                @if ($loan->canRenew())
                                    <form method="POST" action="{{ route('library.loans.renew', $loan) }}" data-confirm="Renew this loan for {{ $loan->copy?->title?->loan_days }} more day(s)?">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-secondary" aria-label="Renew loan for copy {{ $loan->copy?->barcode }}"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Renew</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('library.loans.return', $loan) }}" data-confirm="Register this copy as returned?">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-primary" aria-label="Return copy {{ $loan->copy?->barcode }}"><i class="bi bi-box-arrow-in-left me-1" aria-hidden="true"></i>Return</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty-state"><i class="bi bi-journal" aria-hidden="true"></i>No active library loans.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-upc-scan me-1" aria-hidden="true"></i> Available copies</span>
                <span class="badge-soft green">{{ $availableCopies->count() }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th scope="col">Barcode</th><th scope="col">Title</th><th scope="col">Shelf</th></tr></thead>
                    <tbody>
                        @forelse ($availableCopies as $copy)
                            <tr>
                                <td class="small"><code>{{ $copy->barcode }}</code></td>
                                <td class="small">{{ $copy->title?->title ?? 'Unknown title' }}</td>
                                <td class="small">{{ $copy->shelf_location ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="small text-muted">No copies are currently available.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-clock-history me-1" aria-hidden="true"></i> Recent returns and lost copies</span>
                <span class="badge-soft gray">{{ $returnedLoans->count() }} recent</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th scope="col">Title / barcode</th><th scope="col">Student</th><th scope="col">Outcome</th><th scope="col">Resolved</th><th scope="col" class="text-end">Fine</th><th scope="col">Invoice</th></tr></thead>
                    <tbody>
                        @forelse ($returnedLoans as $loan)
                            <tr>
                                <td class="small">
                                    {{ $loan->copy?->title?->title ?? 'Unknown title' }}
                                    <div class="text-muted"><code>{{ $loan->copy?->barcode }}</code></div>
                                </td>
                                <td class="small">{{ $loan->student?->fullName() }}</td>
                                <td>
                                    <span class="badge-soft {{ $loan->status === \App\Models\LibraryLoan::STATUS_LOST ? 'red' : 'green' }}">{{ $loan->statusLabel() }}</span>
                                </td>
                                <td class="small">{{ ($loan->returned_at ?? $loan->lost_at)?->format('d M Y') }}</td>
                                <td class="small text-end">{{ number_format((float) $loan->fine_amount, 2) }} ETB</td>
                                <td class="small">
                                    @if ($loan->fineInvoice)
                                        @if ($canViewFinance)
                                            <a href="{{ route('finance.invoices.show', $loan->fineInvoice) }}">{{ $loan->fineInvoice->invoice_number }}</a>
                                        @else
                                            {{ $loan->fineInvoice->invoice_number }}
                                        @endif
                                        <div class="text-muted">{{ ucfirst($loan->fineInvoice->status) }}</div>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="small text-muted">No returns or lost copies recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
