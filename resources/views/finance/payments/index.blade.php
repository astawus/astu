@extends('layouts.app')

@section('title', 'Payments')
@section('header', 'Payments')
@section('subtitle', 'Every payment starts as pending. Verification is a separate, audited action.')

@section('actions')
    <a href="{{ route('finance.invoices.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-receipt me-1" aria-hidden="true"></i>Invoices</a>
    <a href="{{ route('finance.reports') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-graph-up me-1" aria-hidden="true"></i>Finance reports</a>
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-hourglass-split" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['pending'] }}</div><div class="stat-label">Pending verification · {{ number_format($stats['pending_amount'], 2) }} ETB</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['verified'] }}</div><div class="stat-label">Verified · {{ number_format($stats['verified_amount'], 2) }} ETB</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-x-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['rejected'] }}</div><div class="stat-label">Rejected</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-shield-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $canVerify ? 'Yes' : 'No' }}</div><div class="stat-label">You can verify payments</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label">Search</label><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Reference, receipt or student" aria-label="Search"></div>
            <div class="col-md-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">Any status</option>
                    @foreach (['pending', 'verified', 'rejected'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Method</label>
                <select name="method" class="form-select form-select-sm" aria-label="Method">
                    <option value="">Any method</option>
                    @foreach ($methods as $method)
                        <option value="{{ $method }}" @selected(request('method') === $method)>{{ ucfirst(str_replace('_', ' ', $method)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-credit-card me-1" aria-hidden="true"></i> Payment records</span>
        <span class="badge-soft blue">{{ $payments->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Submitted</th><th scope="col">Student</th><th scope="col">Invoice</th><th scope="col">Method / reference</th><th scope="col" class="text-end">Amount</th><th scope="col">Status</th><th scope="col" class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td class="small">{{ $payment->created_at?->format('d M Y H:i') }}<div class="text-muted">{{ $payment->submittedBy?->name }}</div></td>
                        <td>
                            <div class="fw-semibold">{{ $payment->student?->fullName() ?? '—' }}</div>
                            <small class="text-muted">{{ $payment->student?->student_number }}</small>
                        </td>
                        <td class="small">
                            @if ($payment->invoice)
                                <a href="{{ route('finance.invoices.show', $payment->invoice) }}" class="text-decoration-none">{{ $payment->invoice->invoice_number }}</a>
                                <div class="text-muted text-capitalize">{{ str_replace('_', ' ', $payment->invoice->category) }}</div>
                            @else
                                —
                            @endif
                        </td>
                        <td class="small">
                            <span class="badge-soft gray">{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</span>
                            <div>{{ $payment->reference ?? '—' }}</div>
                            @if ($payment->provider_transaction_id)<div class="text-muted">{{ $payment->provider_transaction_id }}</div>@endif
                            @if ($payment->receipt_number)<code>{{ $payment->receipt_number }}</code>@endif
                        </td>
                        <td class="text-end fw-semibold">{{ number_format((float) $payment->amount, 2) }}</td>
                        <td>
                            <span class="badge-soft {{ ['verified' => 'green', 'pending' => 'amber', 'rejected' => 'red'][$payment->status] ?? 'gray' }}">{{ ucfirst($payment->status) }}</span>
                            @if ($payment->verified_at)<div class="small text-muted">{{ $payment->verified_at->format('d M Y') }} · {{ $payment->verifier?->name }}</div>@endif
                            @if ($payment->rejection_reason)<div class="small text-danger">{{ $payment->rejection_reason }}</div>@endif
                        </td>
                        <td class="text-end">
                            @if ($payment->status === 'verified')
                                <a href="{{ route('finance.payments.receipt', $payment) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Receipt</a>
                            @elseif ($payment->status === 'pending' && $canVerify)
                                <div class="d-flex gap-1 justify-content-end">
                                    <form method="POST" action="{{ route('finance.payments.verify', $payment) }}">@csrf<button class="btn btn-sm btn-success">Verify</button></form>
                                    <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#reject-{{ $payment->id }}">Reject</button>
                                </div>
                                <div class="modal fade text-start" id="reject-{{ $payment->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <form method="POST" action="{{ route('finance.payments.reject', $payment) }}" class="modal-content">
                                            @csrf
                                            <div class="modal-header"><h5 class="modal-title">Reject {{ number_format((float) $payment->amount, 2) }} ETB payment</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                                            <div class="modal-body"><label class="form-label">Reason *</label><textarea name="rejection_reason" rows="3" class="form-control" required maxlength="500" aria-label="Reason"></textarea></div>
                                            <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-danger">Reject payment</button></div>
                                        </form>
                                    </div>
                                </div>
                            @elseif ($payment->status === 'rejected' && $canVerify && $payment->provider_transaction_id)
                                <form method="POST" action="{{ route('finance.payments.release-reference', $payment) }}" data-confirm="Release this provider transaction reference so the same transaction ID can be submitted again?">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-secondary">Release reference</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-credit-card" aria-hidden="true"></i>No payments match this filter.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($payments->hasPages())
        <div class="card-body py-2">{{ $payments->links() }}</div>
    @endif
</div>
@endsection
