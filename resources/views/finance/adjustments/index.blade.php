@extends('layouts.app')

@section('title', 'Finance adjustments')
@section('header', 'Finance adjustments')
@section('subtitle', 'Explicit ledger adjustment records for approved refunds, scholarships and manual corrections. Records are auditable and never alter payments, receipts or invoice balances automatically.')

@section('actions')
    <a href="{{ route('finance.refunds.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Refunds</a>
    <a href="{{ route('finance.scholarships.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-award me-1" aria-hidden="true"></i>Scholarships</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-journal-text" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['total'] }}</div><div class="stat-label">Adjustment records</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-arrow-down-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['credits'], 2) }}</div><div class="stat-label">Credits (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-arrow-up-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['debits'], 2) }}</div><div class="stat-label">Debits (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-calculator" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['net'], 2) }}</div><div class="stat-label">Net credit (ETB)</div></div></div></div>
</div>

<div class="alert alert-light border small">
    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
    Adjustment entries are explicit general-ledger records posted by a finance officer with the adjust permission. Refund approval and scholarship records remain administrative and do not post automatically; an adjustment here does not verify a payment, issue a receipt, or change an invoice balance or status.
</div>

@if ($canRecord)
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Record an adjustment entry</div>
        <div class="card-body">
            <form method="POST" action="{{ route('finance.adjustments.store') }}" class="row g-2">
                @csrf
                <div class="col-md-3">
                    <label class="form-label">Source *</label>
                    <select name="source" class="form-select form-select-sm" required aria-label="Adjustment source">
                        @foreach ($sources as $value => $label)
                            <option value="{{ $value }}" @selected(old('source', 'manual') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Direction (manual) *</label>
                    <select name="direction" class="form-select form-select-sm" aria-label="Adjustment direction">
                        @foreach ($directions as $value => $label)
                            <option value="{{ $value }}" @selected(old('direction', 'credit') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Amount (ETB) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" class="form-control form-control-sm" required aria-label="Adjustment amount (ETB)">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Reason *</label>
                    <input name="reason" value="{{ old('reason') }}" class="form-control form-control-sm" required maxlength="1000" placeholder="e.g. Refund ledger entry for approved request" aria-label="Adjustment reason">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Approved refund (for refund source)</label>
                    <select name="refund_id" class="form-select form-select-sm" aria-label="Approved refund">
                        <option value="">Select approved refund</option>
                        @foreach ($refunds as $refund)
                            <option value="{{ $refund->id }}" @selected(old('refund_id') == $refund->id)>
                                {{ $refund->payment?->student?->fullName() ?? 'Student' }} - {{ $refund->payment?->receipt_number ?? 'Payment #'.$refund->payment_id }} - {{ number_format((float) $refund->amount, 2) }} ETB
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Active scholarship (for scholarship source)</label>
                    <select name="scholarship_id" class="form-select form-select-sm" aria-label="Active scholarship">
                        <option value="">Select active scholarship</option>
                        @foreach ($scholarships as $scholarship)
                            <option value="{{ $scholarship->id }}" @selected(old('scholarship_id') == $scholarship->id)>
                                {{ $scholarship->student?->fullName() ?? 'Student' }} - {{ $scholarship->name }} - {{ $scholarship->discountLabel() }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Student (for manual source)</label>
                    <select name="student_id" class="form-select form-select-sm" aria-label="Student for manual adjustment">
                        <option value="">Select active student</option>
                        @foreach ($students as $student)
                            <option value="{{ $student->id }}" @selected(old('student_id') == $student->id)>{{ $student->fullName() }} ({{ $student->student_number }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Invoice (optional)</label>
                    <select name="invoice_id" class="form-select form-select-sm" aria-label="Invoice (optional)">
                        <option value="">No specific invoice</option>
                        @foreach ($invoices as $invoice)
                            <option value="{{ $invoice->id }}" @selected(old('invoice_id') == $invoice->id)>
                                {{ $invoice->student?->fullName() ?? 'Student' }} - {{ $invoice->invoice_number }} - balance {{ number_format((float) $invoice->balance, 2) }} ETB
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Academic year (optional)</label>
                    <select name="academic_year_id" class="form-select form-select-sm" aria-label="Academic year (optional)">
                        <option value="">No specific year</option>
                        @foreach ($years as $year)
                            <option value="{{ $year->id }}" @selected(old('academic_year_id') == $year->id)>{{ $year->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Fee type (optional)</label>
                    <select name="fee_type_id" class="form-select form-select-sm" aria-label="Fee type (optional)">
                        <option value="">No specific fee type</option>
                        @foreach ($feeTypes as $feeType)
                            <option value="{{ $feeType->id }}" @selected(old('fee_type_id') == $feeType->id)>{{ $feeType->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-grid align-self-end">
                    <button class="btn btn-sm btn-primary">Record adjustment</button>
                </div>
            </form>
            <p class="text-muted small mb-0 mt-2">Refund adjustments derive the student and invoice from the approved refund (credit only, one record per refund). Scholarship adjustments derive the student, year and fee type from the active scholarship (credit only, one record per scholarship; fixed discounts cap the amount). Manual adjustments require a student, direction and reason.</p>
        </div>
    </div>
@else
    <div class="alert alert-light border small"><i class="bi bi-lock me-1" aria-hidden="true"></i>Your role can view finance adjustments but cannot record them (requires the finance adjust permission).</div>
@endif

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label">Search</label><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Reference, reason, student" aria-label="Search adjustments"></div>
            <div class="col-md-3">
                <label class="form-label">Source</label>
                <select name="source" class="form-select form-select-sm" aria-label="Filter by source">
                    <option value="">Any source</option>
                    @foreach ($sources as $value => $label)
                        <option value="{{ $value }}" @selected(request('source') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Direction</label>
                <select name="direction" class="form-select form-select-sm" aria-label="Filter by direction">
                    <option value="">Any direction</option>
                    @foreach ($directions as $value => $label)
                        <option value="{{ $value }}" @selected(request('direction') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-journal-text me-1" aria-hidden="true"></i> Adjustment records</span>
        <span class="badge-soft blue">{{ $adjustments->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Recorded</th><th scope="col">Reference / source</th><th scope="col">Student / target</th><th scope="col">Direction</th><th scope="col" class="text-end">Amount (ETB)</th><th scope="col">Reason</th></tr></thead>
            <tbody>
                @forelse ($adjustments as $adjustment)
                    <tr>
                        <td class="small">
                            {{ $adjustment->recorded_at?->format('d M Y H:i') ?? $adjustment->created_at?->format('d M Y H:i') }}
                            <div class="text-muted">{{ $adjustment->recorder?->name ?? '-' }}</div>
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $adjustment->reference_number }}</div>
                            <span class="badge-soft gray">{{ $adjustment->sourceLabel() }}</span>
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $adjustment->student?->fullName() ?? '-' }}</div>
                            <small class="text-muted">
                                @if ($adjustment->invoice)
                                    <a href="{{ route('finance.invoices.show', $adjustment->invoice) }}" class="text-decoration-none">{{ $adjustment->invoice->invoice_number }}</a>
                                @endif
                                @if ($adjustment->refund)
                                    Refund #{{ $adjustment->refund->id }}
                                @endif
                                @if ($adjustment->scholarship)
                                    {{ $adjustment->scholarship->name }}
                                @endif
                                @if ($adjustment->academicYear || $adjustment->feeType)
                                    <div>{{ $adjustment->academicYear?->name ?? 'All years' }} - {{ $adjustment->feeType?->name ?? 'All fee types' }}</div>
                                @endif
                            </small>
                        </td>
                        <td><span class="badge-soft {{ $adjustment->direction === 'credit' ? 'green' : 'amber' }}">{{ ucfirst($adjustment->direction) }}</span></td>
                        <td class="text-end fw-semibold">{{ number_format((float) $adjustment->amount, 2) }}</td>
                        <td class="small iems-maxw-280">{{ $adjustment->reason }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-journal-text" aria-hidden="true"></i>No finance adjustment records yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($adjustments->hasPages())
        <div class="card-body py-2">{{ $adjustments->links() }}</div>
    @endif
</div>
@endsection
