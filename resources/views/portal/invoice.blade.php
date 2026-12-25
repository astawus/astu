@extends('layouts.app')

@section('title', 'Invoice '.$invoice->invoice_number)
@section('header', 'Invoice '.$invoice->invoice_number)
@section('subtitle', $invoice->description.' · '.number_format((float) $invoice->balance, 2).' ETB outstanding')

@section('actions')
    <a href="{{ $backRoute }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

@if (session('online_redirect_url'))
    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="small"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Continue to the provider payment page to complete the initiated payment. It remains pending until verified by the finance office.</span>
        <a href="{{ session('online_redirect_url') }}" class="btn btn-sm btn-primary" target="_blank" rel="noopener noreferrer">Open payment page</a>
    </div>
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
                    <div class="col-md-6"><div class="text-muted">Student</div><div class="fw-semibold">{{ $student->fullName() }}</div><div class="text-muted">{{ $student->student_number }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Category</div><div class="fw-semibold text-capitalize">{{ str_replace('_', ' ', $invoice->category) }}</div><div class="text-muted">{{ $invoice->description }}</div></div>
                    <div class="col-md-3"><div class="text-muted">Amount</div><div class="fw-semibold">{{ number_format((float) $invoice->amount, 2) }} {{ $invoice->currency }}</div></div>
                    <div class="col-md-3"><div class="text-muted">Verified paid</div><div class="fw-semibold text-success">{{ number_format((float) $invoice->amount_paid, 2) }}</div></div>
                    <div class="col-md-3"><div class="text-muted">Balance</div><div class="fw-semibold text-danger">{{ number_format((float) $invoice->balance, 2) }}</div></div>
                    <div class="col-md-3"><div class="text-muted">Due date</div><div class="fw-semibold">{{ $invoice->due_date?->format('d M Y') ?? '—' }}</div></div>
                    <div class="col-md-6"><div class="text-muted">Billing period</div><div>{{ $invoice->period_start?->format('d M Y') ?? '—' }} – {{ $invoice->period_end?->format('d M Y') ?? '—' }}</div></div>
                </div>
                @if ($invoice->category === 'lms')
                    <div class="alert alert-info small mt-3 mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Paid LMS courses unlock only after this invoice is fully paid with verified payments. Compulsory school-provided materials remain available while an optional LMS fee is unpaid.</div>
                @elseif ($invoice->category === 'optional_course')
                    <div class="alert alert-info small mt-3 mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>This optional course is billed independently. Its course access unlocks only after this invoice is fully paid with verified payments; compulsory materials are unaffected.</div>
                @endif
                @if (! empty($lmsPolicy) && in_array($invoice->category, ['lms', 'optional_course'], true))
                    <div class="small text-muted mt-2">
                        Billing period: {{ str_replace('_', ' ', $invoice->billing_period ?: ($lmsPolicy['billing_period'] ?? 'one_time')) }}
                        &middot; grace: {{ (int) ($lmsPolicy['grace_period_days'] ?? 0) }} day(s)
                        &middot; overdue rule: {{ str_replace('_', ' ', (string) ($lmsPolicy['suspension_rule'] ?? 'suspend_after_grace')) }}
                        &middot; refund policy: {{ str_replace('_', ' ', (string) ($lmsPolicy['refund_policy'] ?? 'administrative_review')) }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        @if ($invoice->status !== 'paid')
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-wallet2 me-1" aria-hidden="true"></i> Submit a payment</div>
                <div class="card-body">
                    @php($paymentInstructions = trim((string) $student->school?->setting('payment_instructions', '')))
                    @php($paymentContact = trim((string) $student->school?->setting('payment_contact', '')))
                    @if ($paymentInstructions !== '')
                        <div class="alert alert-light border small">
                            <div class="fw-semibold mb-1"><i class="bi bi-bank me-1" aria-hidden="true"></i>Payment instructions</div>
                            <div class="iems-pre-line">{{ $paymentInstructions }}</div>
                            @if ($paymentContact !== '')
                                <div class="text-muted mt-1">Finance office contact: {{ $paymentContact }}</div>
                            @endif
                        </div>
                    @endif
                    @if ($onlinePayment['available'])
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-semibold small"><i class="bi bi-phone me-1" aria-hidden="true"></i>Pay online</span>
                                <span class="badge-soft {{ $onlinePayment['mode'] === 'live' ? 'green' : 'amber' }}">{{ ucfirst($onlinePayment['gateway'] ?? 'online') }} · {{ $onlinePayment['mode'] }}</span>
                            </div>
                            <form method="POST" action="{{ $initiateRoute }}" class="row g-2">
                                @csrf
                                <div class="col-md-6"><label class="form-label">Amount (ETB) *</label><input type="number" step="0.01" min="0.01" max="{{ (float) $invoice->balance }}" name="amount" value="{{ old('amount', (float) $invoice->balance) }}" class="form-control form-control-sm" required aria-label="Amount (ETB)"></div>
                                <div class="col-md-6"><label class="form-label">Payer phone</label><input name="payer_phone" value="{{ old('payer_phone', auth()->user()->phone) }}" class="form-control form-control-sm" maxlength="30" placeholder="09..." aria-label="Payer phone"></div>
                                <div class="col-12">
                                    @if ($onlinePayment['mode'] === 'live')
                                        <div class="alert alert-info small mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>This starts a live payment with the school's provider. The invoice changes only after the provider confirms and the finance office verifies the payment.</div>
                                    @else
                                        <div class="alert alert-warning small mb-0"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Sandbox mode: no real payment is started and no money moves. The payment is recorded as pending for workflow testing only.</div>
                                    @endif
                                </div>
                                <div class="col-12 d-grid"><button class="btn btn-sm btn-outline-primary"><i class="bi bi-phone me-1" aria-hidden="true"></i>Initiate online payment</button></div>
                            </form>
                        </div>
                        <hr>
                    @else
                        <div class="alert alert-secondary small"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ $onlinePayment['reason'] }} Use the manual payment form below to submit a payment reference for verification.</div>
                    @endif
                    <div class="fw-semibold small mb-2"><i class="bi bi-bank me-1" aria-hidden="true"></i>Submit a manual payment reference</div>
                    <form method="POST" action="{{ $paymentRoute }}" class="row g-2">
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
                        <div class="col-md-6"><label class="form-label">Transaction ID</label><input name="provider_transaction_id" value="{{ old('provider_transaction_id') }}" class="form-control form-control-sm" maxlength="120" placeholder="Provider transaction ID" aria-label="Transaction ID"></div>
                        <div class="col-md-6"><label class="form-label">Payer phone</label><input name="payer_phone" value="{{ old('payer_phone') }}" class="form-control form-control-sm" maxlength="30" placeholder="09..." aria-label="Payer phone"></div>
                        <div class="col-md-6"><label class="form-label">Paid at</label><input type="datetime-local" name="paid_at" value="{{ old('paid_at', now()->format('Y-m-d\TH:i')) }}" class="form-control form-control-sm" aria-label="Paid at"></div>
                        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control form-control-sm" maxlength="500" aria-label="Notes">{{ old('notes') }}</textarea></div>
                        <div class="col-12">
                            <div class="alert alert-warning small mb-0"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Your payment is submitted as pending. The school finance office must verify it before the balance changes.</div>
                        </div>
                        <div class="col-12 d-grid"><button class="btn btn-sm btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Submit payment for verification</button></div>
                    </form>
                </div>
            </div>
        @else
            <div class="card h-100"><div class="card-body d-flex align-items-center justify-content-center"><div class="text-center"><i class="bi bi-check-circle fs-1 text-success" aria-hidden="true"></i><div class="fw-semibold mt-2">This invoice is fully paid.</div><div class="small text-muted">Verified payments total {{ number_format((float) $invoice->amount_paid, 2) }} ETB.</div></div></div></div>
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
            <thead><tr><th scope="col">Date</th><th scope="col">Method</th><th scope="col">Reference</th><th scope="col" class="text-end">Amount</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @forelse ($invoice->payments as $payment)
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
                        <td><span class="badge-soft {{ ['verified' => 'green', 'pending' => 'amber', 'rejected' => 'red'][$payment->status] ?? 'gray' }}">{{ ucfirst($payment->status) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty-state"><i class="bi bi-credit-card" aria-hidden="true"></i>No payments submitted for this invoice yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
