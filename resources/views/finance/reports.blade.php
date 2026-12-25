@extends('layouts.app')

@section('title', 'Finance reports')
@section('header', 'Finance reports')
@section('subtitle', 'Billing, verified collections and outstanding balances derived from invoices and verified payments.')

@section('actions')
    <a href="{{ route('finance.payments.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-credit-card me-1" aria-hidden="true"></i>Payments</a>
    <a href="{{ route('reports.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>All reports</a>
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Academic year</label>
                <select name="academic_year_id" class="form-select form-select-sm" data-auto-submit aria-label="Academic year">
                    @foreach ($years as $item)
                        <option value="{{ $item->id }}" @selected($year?->id == $item->id)>{{ $item->name }}{{ $item->is_current ? ' (current)' : '' }}</option>
                    @endforeach
                    @if ($years->isEmpty())
                        <option value="">No academic year</option>
                    @endif
                </select>
            </div>
            <div class="col-md-8 small text-muted">Outstanding balances use invoice balances, which are computed from verified payments only.</div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-cash-stack" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['billed'], 2) }}</div><div class="stat-label">Billed (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['collected'], 2) }}</div><div class="stat-label">Collected (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-exclamation-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($totals['outstanding'], 2) }}</div><div class="stat-label">Outstanding (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $collectionRate !== null ? number_format($collectionRate, 1).'%' : '—' }}</div><div class="stat-label">Collection rate</div></div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="border rounded p-3 bg-white text-center"><div class="fs-4 fw-bold">{{ $totals['invoices'] }}</div><div class="small text-muted">Invoices</div></div></div>
    <div class="col-6 col-xl-3"><div class="border rounded p-3 bg-white text-center"><div class="fs-4 fw-bold text-success">{{ $totals['paid'] }}</div><div class="small text-muted">Fully paid</div></div></div>
    <div class="col-6 col-xl-3"><div class="border rounded p-3 bg-white text-center"><div class="fs-4 fw-bold text-warning">{{ $totals['partial'] }}</div><div class="small text-muted">Partially paid</div></div></div>
    <div class="col-6 col-xl-3"><div class="border rounded p-3 bg-white text-center"><div class="fs-4 fw-bold text-danger">{{ $totals['unpaid'] }}</div><div class="small text-muted">Unpaid</div></div></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-tags me-1" aria-hidden="true"></i> By category</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Category</th><th scope="col" class="text-end">Invoices</th><th scope="col" class="text-end">Billed</th><th scope="col" class="text-end">Collected</th><th scope="col" class="text-end">Outstanding</th></tr></thead>
                    <tbody>
                        @forelse ($byCategory as $row)
                            <tr>
                                <td class="text-capitalize">{{ str_replace('_', ' ', $row['category']) }}</td>
                                <td class="text-end">{{ $row['count'] }}</td>
                                <td class="text-end">{{ number_format($row['billed'], 2) }}</td>
                                <td class="text-end text-success">{{ number_format($row['collected'], 2) }}</td>
                                <td class="text-end text-danger">{{ number_format($row['outstanding'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted small">No invoices for this year.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-mortarboard me-1" aria-hidden="true"></i> By grade</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Grade</th><th scope="col" class="text-end">Billed</th><th scope="col" class="text-end">Collected</th><th scope="col" class="text-end">Outstanding</th></tr></thead>
                    <tbody>
                        @forelse ($byGrade as $row)
                            <tr>
                                <td>{{ $row['grade'] }}</td>
                                <td class="text-end">{{ number_format($row['billed'], 2) }}</td>
                                <td class="text-end text-success">{{ number_format($row['collected'], 2) }}</td>
                                <td class="text-end text-danger">{{ number_format($row['outstanding'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted small">No invoices for this year.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-credit-card-2-front me-1" aria-hidden="true"></i> Verified payments by method</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th scope="col">Method</th><th scope="col" class="text-end">Payments</th><th scope="col" class="text-end">Total (ETB)</th></tr></thead>
            <tbody>
                @forelse ($methods as $row)
                    <tr>
                        <td class="text-capitalize">{{ str_replace('_', ' ', $row->method) }}</td>
                        <td class="text-end">{{ $row->count }}</td>
                        <td class="text-end fw-semibold">{{ number_format((float) $row->total, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-muted small">No verified payments for this year.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="row g-4 mt-1 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-pie-chart me-1" aria-hidden="true"></i> Revenue breakdown</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Revenue stream</th><th scope="col" class="text-end">Billed (ETB)</th></tr></thead>
                    <tbody>
                        <tr><td>School fees</td><td class="text-end">{{ number_format($revenue['school_fees'], 2) }}</td></tr>
                        <tr><td>LMS access fees (separate)</td><td class="text-end">{{ number_format($revenue['lms'], 2) }}</td></tr>
                        <tr><td>Optional course fees (separate)</td><td class="text-end">{{ number_format($revenue['optional_course'], 2) }}</td></tr>
                        <tr><td>Registration fees</td><td class="text-end">{{ number_format($revenue['registration'], 2) }}</td></tr>
                        <tr><td>Other categories</td><td class="text-end">{{ number_format($revenue['other'], 2) }}</td></tr>
                        <tr class="fw-semibold"><td>Total</td><td class="text-end">{{ number_format($revenue['total'], 2) }}</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="card-footer small text-muted">
                Active fee exemptions for this period: {{ $exemptionsCount }}. Discounts: {{ number_format($totals['discounts'], 2) }} ETB; scholarships: {{ number_format($totals['scholarships'], 2) }} ETB. Balances are computed from verified payments only.
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Refunds summary</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Status</th><th scope="col" class="text-end">Requests</th><th scope="col" class="text-end">Amount (ETB)</th></tr></thead>
                    <tbody>
                        <tr><td>Pending review</td><td class="text-end">{{ $refunds['pending_count'] }}</td><td class="text-end">{{ number_format($refunds['pending_amount'], 2) }}</td></tr>
                        <tr><td>Approved</td><td class="text-end">{{ $refunds['approved_count'] }}</td><td class="text-end">{{ number_format($refunds['approved_amount'], 2) }}</td></tr>
                        <tr><td>Rejected</td><td class="text-end">{{ $refunds['rejected_count'] }}</td><td class="text-end">{{ number_format($refunds['rejected_amount'], 2) }}</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="card-footer small text-muted">Refunds are administrative records against verified payments and never change verified payment totals automatically.</div>
        </div>
    </div>
</div>

@if ($revenueShares['enabled'])
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Configured revenue shares</div>
        <div class="card-body">
            <div class="row g-3 small">
                <div class="col-md-4"><div class="text-muted">Admin share ({{ number_format($revenueShares['admin_percent'], 1) }}%)</div><div class="fw-semibold">{{ number_format((float) $revenueShares['admin_amount'], 2) }} ETB</div></div>
                <div class="col-md-4"><div class="text-muted">Instructor share ({{ number_format($revenueShares['instructor_percent'], 1) }}%)</div><div class="fw-semibold">{{ number_format((float) $revenueShares['instructor_amount'], 2) }} ETB</div></div>
                <div class="col-md-4"><div class="text-muted">School retained</div><div class="fw-semibold">{{ number_format((float) $revenueShares['school_amount'], 2) }} ETB</div></div>
            </div>
            <div class="form-text mt-2">Shares are applied to verified collections and are shown only because revenue sharing is enabled in Finance settings.</div>
        </div>
    </div>
@endif

<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-calendar-day me-1" aria-hidden="true"></i> Daily transactions</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Date</th><th scope="col" class="text-end">Payments</th><th scope="col" class="text-end">Total (ETB)</th></tr></thead>
                    <tbody>
                        @forelse ($dailyTransactions as $row)
                            <tr><td>{{ $row['date'] }}</td><td class="text-end">{{ $row['count'] }}</td><td class="text-end">{{ number_format($row['total'], 2) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-muted small">No verified transactions.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-calendar-month me-1" aria-hidden="true"></i> Monthly transactions</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Month</th><th scope="col" class="text-end">Payments</th><th scope="col" class="text-end">Total (ETB)</th></tr></thead>
                    <tbody>
                        @forelse ($monthlyTransactions as $row)
                            <tr><td>{{ $row['month'] }}</td><td class="text-end">{{ $row['count'] }}</td><td class="text-end">{{ number_format($row['total'], 2) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-muted small">No verified transactions.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-calendar-range me-1" aria-hidden="true"></i> Annual transactions</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Year</th><th scope="col" class="text-end">Payments</th><th scope="col" class="text-end">Total (ETB)</th></tr></thead>
                    <tbody>
                        @forelse ($annualTransactions as $row)
                            <tr><td>{{ $row['year'] }}</td><td class="text-end">{{ $row['count'] }}</td><td class="text-end">{{ number_format($row['total'], 2) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-muted small">No verified transactions.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-receipt me-1" aria-hidden="true"></i> Recent verified receipts and payment history</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Receipt</th><th scope="col">Student</th><th scope="col">Method</th><th scope="col">Verified</th><th scope="col" class="text-end">Amount (ETB)</th></tr></thead>
                    <tbody>
                        @forelse ($receiptHistory as $payment)
                            <tr>
                                <td class="small">{{ $payment->receipt_number ?: 'Pending receipt' }}</td>
                                <td class="small">{{ $payment->student?->fullName() ?? 'Removed student' }}</td>
                                <td class="small text-capitalize">{{ str_replace('_', ' ', $payment->method) }}</td>
                                <td class="small">{{ $payment->verified_at?->format('d M Y H:i') ?? '-' }}</td>
                                <td class="text-end fw-semibold">{{ number_format((float) $payment->amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted small">No verified payment receipts for this year.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-building me-1" aria-hidden="true"></i> School summary</div>
            <div class="card-body small">
                <div class="fw-semibold mb-2">{{ $school?->name ?? 'Current school' }}</div>
                <div class="row g-2">
                    <div class="col-6"><div class="text-muted">School fees billed</div><div class="fw-semibold">{{ number_format($revenue['school_fees'], 2) }} ETB</div></div>
                    <div class="col-6"><div class="text-muted">LMS access billed</div><div class="fw-semibold">{{ number_format($revenue['lms'], 2) }} ETB</div></div>
                    <div class="col-6"><div class="text-muted">Optional courses billed</div><div class="fw-semibold">{{ number_format($revenue['optional_course'], 2) }} ETB</div></div>
                    <div class="col-6"><div class="text-muted">Registration billed</div><div class="fw-semibold">{{ number_format($revenue['registration'], 2) }} ETB</div></div>
                    <div class="col-6"><div class="text-muted">Verified collections</div><div class="fw-semibold text-success">{{ number_format($totals['collected'], 2) }} ETB</div></div>
                    <div class="col-6"><div class="text-muted">Outstanding balance</div><div class="fw-semibold text-danger">{{ number_format($totals['outstanding'], 2) }} ETB</div></div>
                    <div class="col-6"><div class="text-muted">Total discounts</div><div class="fw-semibold">{{ number_format($totals['discounts'], 2) }} ETB</div></div>
                    <div class="col-6"><div class="text-muted">Total scholarships</div><div class="fw-semibold">{{ number_format($totals['scholarships'], 2) }} ETB</div></div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
