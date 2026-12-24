@extends('layouts.app')

@section('title', 'Invoice '.$invoice->invoice_number)
@section('header', 'Invoice '.$invoice->invoice_number)
@section('subtitle', $invoice->student?->fullName().' · '.$invoice->student?->student_number.' · '.ucfirst(str_replace('_', ' ', $invoice->category)).' · '.number_format((float) $invoice->balance, 2).' ETB outstanding')

@section('actions')
    <a href="{{ route('finance.invoices.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Invoices</a>
    @if ($invoice->student)
        <a href="{{ route('students.show', $invoice->student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person me-1" aria-hidden="true"></i>Student</a>
    @endif
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-receipt me-1" aria-hidden="true"></i> Invoice summary</span>
                <span class="badge-soft {{ ['paid' => 'green', 'partial' => 'amber', 'unpaid' => 'red', 'cancelled' => 'gray'][$invoice->status] ?? 'gray' }}">{{ ucfirst($invoice->status) }}</span>
            </div>
            <div class="card-body">
                <div class="row g-3 small">
                    <div class="col-md-6"><div class="text-muted">Student</div><div class="fw-semibold">{{ $invoice->student?->fullName() }}</div><div class="text-muted">{{ $invoice->student?->student_number }} · {{ $invoice->student?->activeEnrollment?->gradeLevel?->name }} {{ $invoice->student?->activeEnrollment?->section?->name }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Description</div><div class="fw-semibold">{{ $invoice->description }}</div><div class="text-muted">{{ $invoice->feeStructure?->name ?? ucfirst(str_replace('_', ' ', $invoice->category)) }}</div></div>
                    <div class="col-md-3"><div class="text-muted">Amount</div><div class="fw-semibold">{{ number_format((float) $invoice->amount, 2) }} {{ $invoice->currency }}</div></div>
                    <div class="col-md-3"><div class="text-muted">Verified paid</div><div class="fw-semibold text-success">{{ number_format((float) $invoice->amount_paid, 2) }}</div></div>
                    <div class="col-md-3"><div class="text-muted">Balance</div><div class="fw-semibold text-danger">{{ number_format((float) $invoice->balance, 2) }}</div></div>
                    <div class="col-md-3"><div class="text-muted">Due date</div><div class="fw-semibold">{{ $invoice->due_date?->format('d M Y') ?? '—' }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Billing period</div><div>{{ $invoice->period_start?->format('d M Y') ?? '—' }} – {{ $invoice->period_end?->format('d M Y') ?? '—' }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Guardian contact</div><div>{{ $invoice->student?->primaryGuardian()?->full_name ?? '—' }} {{ $invoice->student?->primaryGuardian()?->phone ? ' · '.$invoice->student->primaryGuardian()->phone : '' }}</div></div>
                </div>
                @if ($invoice->category === 'lms')
                    <div class="alert alert-info small mt-3 mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>This is an LMS access invoice. Paid-course enrolment is unlocked only after this invoice is fully paid with verified payments.</div>
                @endif
                @if ($invoice->category === 'library_fine')
                    <div class="alert alert-warning small mt-3 mb-0"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>This is a library fine invoice. Returning the book does not settle the fine: a finance officer must verify a payment before the balance changes.</div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        @if ($canManage && $invoice->status !== 'paid')
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-wallet2 me-1" aria-hidden="true"></i> Record a payment</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('finance.payments.store', $invoice) }}" class="row g-2">
                        @csrf
                        <div class="col-md-6"><label class="form-label">Amount (ETB) *</label><input type="number" step="0.01" min="0.01" max="{{ (float) $invoice->balance }}" name="amount" value="{{ old('amount', (float) $invoice->balance) }}" class="form-control form-control-sm" required aria-label="Amount (ETB)"></div>
                        <div class="col-md-6">
                            <label class="form-label">Method *</label>
                            <select name="method" class="form-select form-select-sm" required aria-label="Method">
                                @foreach (\App\Models\Payment::METHODS as $method)
                                    <option value="{{ $method }}" @selected(old('method', 'manual') === $method)>{{ ucfirst(str_replace('_', ' ', $method)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6"><label class="form-label">Reference</label><input name="reference" value="{{ old('reference') }}" class="form-control form-control-sm" maxlength="120" placeholder="Bank / receipt reference" aria-label="Reference"></div>
                        <div class="col-md-6"><label class="form-label">Provider transaction ID</label><input name="provider_transaction_id" value="{{ old('provider_transaction_id') }}" class="form-control form-control-sm" maxlength="120" aria-label="Provider transaction ID"></div>
                        <div class="col-md-6"><label class="form-label">Payer phone</label><input name="payer_phone" value="{{ old('payer_phone') }}" class="form-control form-control-sm" maxlength="30" placeholder="09…" aria-label="Payer phone"></div>
                        <div class="col-md-6"><label class="form-label">Paid at</label><input type="datetime-local" name="paid_at" value="{{ old('paid_at', now()->format('Y-m-d\TH:i')) }}" class="form-control form-control-sm" aria-label="Paid at"></div>
                        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control form-control-sm" maxlength="500" aria-label="Notes">{{ old('notes') }}</textarea></div>
                        <div class="col-12">
                            <div class="alert alert-warning small mb-0"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>The payment is recorded as pending. A finance officer must verify it before it affects the balance or unlocks LMS access.</div>
                        </div>
                        <div class="col-12 d-grid"><button class="btn btn-sm btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Submit payment for verification</button></div>
                    </form>
                </div>
            </div>
        @elseif ($invoice->status === 'paid')
            <div class="card h-100"><div class="card-body d-flex align-items-center justify-content-center"><div class="text-center"><i class="bi bi-check-circle fs-1 text-success" aria-hidden="true"></i><div class="fw-semibold mt-2">This invoice is fully paid.</div><div class="small text-muted">Verified payments total {{ number_format((float) $invoice->amount_paid, 2) }} ETB.</div></div></div></div>
        @else
            <div class="card h-100"><div class="card-body d-flex align-items-center justify-content-center"><div class="text-center"><i class="bi bi-lock fs-1 text-muted" aria-hidden="true"></i><div class="fw-semibold mt-2">View only</div><div class="small text-muted">You do not have permission to record payments on this invoice.</div></div></div></div>
        @endif
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-credit-card me-1" aria-hidden="true"></i> Payment history</span>
        <span class="badge-soft blue">{{ $invoice->payments->count() }} record(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Date</th><th scope="col">Method</th><th scope="col">Reference</th><th scope="col" class="text-end">Amount</th><th scope="col">Status</th><th scope="col">Verified by</th><th scope="col" class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($invoice->payments->sortByDesc('created_at') as $payment)
                    <tr>
                        <td class="small">{{ $payment->paid_at?->format('d M Y H:i') ?? $payment->created_at?->format('d M Y H:i') }}</td>
                        <td class="text-capitalize small">{{ str_replace('_', ' ', $payment->method) }}</td>
                        <td class="small">
                            <div>{{ $payment->reference ?? '—' }}</div>
                            @if ($payment->provider_transaction_id)<div class="text-muted">{{ $payment->provider_transaction_id }}</div>@endif
                            @if ($payment->receipt_number)<div><code>{{ $payment->receipt_number }}</code></div>@endif
                            @if ($payment->rejection_reason)<div class="text-danger">{{ $payment->rejection_reason }}</div>@endif
                        </td>
                        <td class="text-end fw-semibold">{{ number_format((float) $payment->amount, 2) }}</td>
                        <td>
                            <span class="badge-soft {{ ['verified' => 'green', 'pending' => 'amber', 'rejected' => 'red'][$payment->status] ?? 'gray' }}">{{ ucfirst($payment->status) }}</span>
                            <div class="small text-muted">Submitted by {{ $payment->submittedBy?->name ?? '—' }}</div>
                        </td>
                        <td class="small">{{ $payment->verifier?->name ?? '—' }}<div class="text-muted">{{ $payment->verified_at?->format('d M Y H:i') }}</div></td>
                        <td class="text-end">
                            <div class="d-flex flex-column gap-1 align-items-end">
                                @if ($payment->status === 'verified')
                                    <a href="{{ route('finance.payments.receipt', $payment) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Receipt</a>
                                @endif
                                @if ($canVerify && $payment->status === 'pending')
                                    <form method="POST" action="{{ route('finance.payments.verify', $payment) }}" data-confirm="Verify this payment and update the invoice balance?">
                                        @csrf
                                        <button class="btn btn-sm btn-success w-100"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Verify</button>
                                    </form>
                                    <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#reject-{{ $payment->id }}">Reject</button>
                                    <div class="modal fade text-start" id="reject-{{ $payment->id }}" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog">
                                            <form method="POST" action="{{ route('finance.payments.reject', $payment) }}" class="modal-content">
                                                @csrf
                                                <div class="modal-header"><h5 class="modal-title">Reject payment</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                                                <div class="modal-body">
                                                    <label class="form-label">Reason *</label>
                                                    <textarea name="rejection_reason" rows="3" class="form-control" required maxlength="500" placeholder="e.g. transaction reference not found" aria-label="Reason"></textarea>
                                                </div>
                                                <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-danger">Reject payment</button></div>
                                            </form>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-credit-card" aria-hidden="true"></i>No payments recorded for this invoice.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
