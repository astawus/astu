@extends('layouts.app')

@section('title', 'Payments · '.$student->fullName())
@section('header', $student->fullName().' — payments')
@section('subtitle', 'Fee obligations, invoices and payment history for this child.')

@section('actions')
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('portal.parent.resources', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-collection me-1" aria-hidden="true"></i>Resources</a>
@endsection

@section('content')
@include('portal.parent._nav', ['student' => $student])

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon {{ $outstanding > 0 ? 'red' : 'green' }}"><i class="bi bi-cash-coin" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($outstanding, 2) }}</div><div class="stat-label">Outstanding balance (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($verified_total, 2) }}</div><div class="stat-label">Verified payments (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-hourglass-split" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($pending_total, 2) }}</div><div class="stat-label">Pending verification (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-receipt" aria-hidden="true"></i></div><div><div class="stat-value">{{ $obligations->count() }}</div><div class="stat-label">Open obligations</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-receipt me-1" aria-hidden="true"></i> Invoices and obligations</span>
        <span class="badge-soft red">{{ $obligations->count() }} open</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Invoice</th>
                    <th scope="col">Category</th>
                    <th scope="col">Due date</th>
                    <th scope="col" class="text-end">Amount</th>
                    <th scope="col" class="text-end">Verified paid</th>
                    <th scope="col" class="text-end">Balance</th>
                    <th scope="col">Status</th>
                    <th scope="col"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($invoices as $invoice)
                    <tr>
                        <td>
                            <code>{{ $invoice->invoice_number }}</code>
                            <div class="small text-muted">{{ $invoice->description }}</div>
                        </td>
                        <td class="small text-capitalize">{{ str_replace('_', ' ', $invoice->category) }}</td>
                        <td class="small text-nowrap">{{ $invoice->due_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end small">{{ number_format((float) $invoice->amount, 2) }} {{ $invoice->currency }}</td>
                        <td class="text-end small">{{ number_format((float) $invoice->amount_paid, 2) }}</td>
                        <td class="text-end small {{ (float) $invoice->balance > 0 ? 'text-danger' : 'text-success' }}">{{ number_format((float) $invoice->balance, 2) }}</td>
                        <td><span class="badge-soft {{ ['paid' => 'green', 'partial' => 'amber', 'unpaid' => 'red', 'cancelled' => 'gray'][$invoice->status] ?? 'gray' }}">{{ ucfirst($invoice->status) }}</span></td>
                        <td class="text-end">
                            <a href="{{ route('portal.parent.invoices.show', [$student, $invoice]) }}" class="btn btn-sm btn-outline-primary">Open</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty-state"><i class="bi bi-receipt" aria-hidden="true"></i>No invoices have been issued for this child.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body small text-muted border-top">Open an invoice to submit a manual payment reference or start an online payment where the school has configured a gateway. Invoice balances change only after the finance office verifies a payment.</div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-wallet2 me-1" aria-hidden="true"></i> Payment history</span>
        <span class="badge-soft blue">{{ $payments->count() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Submitted</th>
                    <th scope="col">Invoice</th>
                    <th scope="col">Method</th>
                    <th scope="col">Reference</th>
                    <th scope="col" class="text-end">Amount</th>
                    <th scope="col">Status</th>
                    <th scope="col">Verified</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td class="small text-nowrap">{{ ($payment->paid_at ?? $payment->created_at)?->format('d M Y H:i') ?? '—' }}</td>
                        <td class="small"><code>{{ $payment->invoice?->invoice_number ?? '—' }}</code></td>
                        <td class="small text-capitalize">{{ str_replace('_', ' ', $payment->method) }}</td>
                        <td class="small">{{ $payment->reference ?? $payment->provider_transaction_id ?? '—' }}</td>
                        <td class="text-end small">{{ number_format((float) $payment->amount, 2) }} {{ $payment->invoice?->currency ?? 'ETB' }}</td>
                        <td><span class="badge-soft {{ ['verified' => 'green', 'pending' => 'amber', 'rejected' => 'red'][$payment->status] ?? 'gray' }}">{{ ucfirst($payment->status) }}</span></td>
                        <td class="small text-nowrap">{{ $payment->verified_at?->format('d M Y') ?? 'Pending' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-wallet2" aria-hidden="true"></i>No payments have been submitted for this child yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
