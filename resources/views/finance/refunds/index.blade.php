@extends('layouts.app')

@section('title', 'Refunds')
@section('header', 'Refunds')
@section('subtitle', 'Refund requests against verified payments. Approval is an administrative record; verified payments and invoice balances are not changed automatically.')

@section('actions')
    <a href="{{ route('finance.payments.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-credit-card me-1" aria-hidden="true"></i>Payments</a>
    <a href="{{ route('finance.scholarships.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-award me-1" aria-hidden="true"></i>Scholarships</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-hourglass-split" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['pending'] }}</div><div class="stat-label">Pending - {{ number_format($stats['pending_amount'], 2) }} ETB</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['approved'] }}</div><div class="stat-label">Approved - {{ number_format($stats['approved_amount'], 2) }} ETB</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-x-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['rejected'] }}</div><div class="stat-label">Rejected</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-shield-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $canApprove ? 'Yes' : 'No' }}</div><div class="stat-label">You can approve refunds</div></div></div></div>
</div>

<div class="alert alert-light border small">
    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
    Refunds are recorded for audit and reporting only. Approving a refund does not alter a verified payment, its receipt, or the invoice ledger; any ledger correction must be handled separately by finance.
</div>

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Request a refund</div>
    <div class="card-body">
        @if ($payments->isEmpty())
            <p class="text-muted small mb-0">No verified payments have a refundable balance available.</p>
        @else
            @can('finance.manage')
                <form method="POST" action="{{ route('finance.refunds.store', ['payment' => '__PAYMENT__']) }}" id="refundForm" class="row g-2">
                    @csrf
                    <div class="col-md-5">
                        <label class="form-label">Verified payment *</label>
                        <select name="payment_id" class="form-select form-select-sm" required data-refund-payment data-refund-form="refundForm" data-refund-base="{{ url('finance/payments') }}" aria-label="Verified payment">
                            <option value="">Select payment</option>
                            @foreach ($payments as $payment)
                                <option value="{{ $payment->id }}" @selected(old('payment_id') == $payment->id)>
                                    {{ $payment->student?->fullName() ?? 'Student' }} - {{ $payment->receipt_number ?? 'Payment #'.$payment->id }} - {{ number_format((float) $payment->amount, 2) }} ETB (refundable {{ number_format($payment->refundableAmount(), 2) }} ETB)
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Amount (ETB) *</label>
                        <input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" class="form-control form-control-sm" required aria-label="Amount (ETB)">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Reason *</label>
                        <input name="reason" value="{{ old('reason') }}" class="form-control form-control-sm" required maxlength="1000" placeholder="e.g. withdrawn before term" aria-label="Reason">
                    </div>
                    <div class="col-md-2 d-grid align-self-end">
                        <button class="btn btn-sm btn-primary">Submit request</button>
                    </div>
                </form>
            @else
                <p class="text-muted small mb-0"><i class="bi bi-lock me-1" aria-hidden="true"></i>Your role can view refunds but cannot request them (requires the finance manage permission).</p>
            @endcan
        @endif
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">Any status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Refund requests</span>
        <span class="badge-soft blue">{{ $refunds->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Requested</th><th scope="col">Student / payment</th><th scope="col" class="text-end">Amount</th><th scope="col">Reason</th><th scope="col">Status</th><th scope="col" class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($refunds as $refund)
                    <tr>
                        <td class="small">
                            {{ $refund->created_at?->format('d M Y H:i') }}
                            <div class="text-muted">{{ $refund->requester?->name ?? '-' }}</div>
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $refund->payment?->student?->fullName() ?? '-' }}</div>
                            <small class="text-muted">
                                @if ($refund->payment?->invoice)
                                    <a href="{{ route('finance.invoices.show', $refund->payment->invoice) }}" class="text-decoration-none">{{ $refund->payment->invoice->invoice_number }}</a> -
                                @endif
                                {{ $refund->payment?->receipt_number ?? 'Payment #'.$refund->payment_id }}
                            </small>
                        </td>
                        <td class="text-end fw-semibold">{{ number_format((float) $refund->amount, 2) }}</td>
                        <td class="small iems-maxw-280">{{ $refund->reason }}</td>
                        <td>
                            <span class="badge-soft {{ ['approved' => 'green', 'pending' => 'amber', 'rejected' => 'red'][$refund->status] ?? 'gray' }}">{{ ucfirst($refund->status) }}</span>
                            @if ($refund->approved_at)
                                <div class="small text-muted">{{ $refund->approved_at->format('d M Y') }} - {{ $refund->approver?->name }}</div>
                            @endif
                        </td>
                        <td class="text-end">
                            @if ($canApprove && $refund->isPending())
                                <div class="d-flex gap-1 justify-content-end">
                                    <form method="POST" action="{{ route('finance.refunds.approve', $refund) }}" data-confirm="Approve this refund as an administrative record? The invoice balance will not change.">
                                        @csrf
                                        <button class="btn btn-sm btn-success">Approve</button>
                                    </form>
                                    <form method="POST" action="{{ route('finance.refunds.reject', $refund) }}" data-confirm="Reject this refund request?">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-danger">Reject</button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>No refund requests recorded.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($refunds->hasPages())
        <div class="card-body py-2">{{ $refunds->links() }}</div>
    @endif
</div>
@endsection
