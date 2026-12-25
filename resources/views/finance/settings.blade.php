@extends('layouts.app')

@section('title', 'Finance settings')
@section('header', 'Finance settings')
@section('subtitle', 'Payment instructions shown to students and guardians on portal invoice pages.')

@section('actions')
    <a href="{{ route('finance.invoices.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Invoices</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><i class="bi bi-bank me-1" aria-hidden="true"></i> Payment instructions</div>
            <div class="card-body">
                @if ($canManage)
                    <form method="POST" action="{{ route('finance.settings.update') }}" class="row g-3">
                        @csrf
                        <div class="col-12">
                            <label class="form-label" for="paymentInstructions">Manual payment instructions</label>
                            <textarea id="paymentInstructions" name="payment_instructions" rows="5" class="form-control form-control-sm" maxlength="2000" placeholder="e.g. Pay at the school finance office or deposit to account 1000... and submit the reference above.">{{ old('payment_instructions', $paymentInstructions) }}</textarea>
                            <div class="form-text">Shown on student and parent portal invoice pages before the manual payment reference form. Leave blank to hide the card.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="paymentContact">Finance office contact</label>
                            <input id="paymentContact" name="payment_contact" value="{{ old('payment_contact', $paymentContact) }}" class="form-control form-control-sm" maxlength="150" placeholder="Phone or email">
                            <div class="form-text">Shown under the instructions so students/guardians know who to contact about a payment.</div>
                        </div>
                        <div class="col-12"><hr class="my-2"></div>
                        <div class="col-12"><div class="fw-semibold small">Optional revenue sharing</div><div class="form-text">Disabled by default. When enabled, shares are shown in finance reports and must total 100% or less.</div></div>
                        <div class="col-md-4">
                            <div class="form-check mt-1">
                                <input class="form-check-input" type="checkbox" name="revenue_share_enabled" value="1" id="revenueShareEnabled" @checked(old('revenue_share_enabled', $revenueShareEnabled))>
                                <label class="form-check-label small" for="revenueShareEnabled">Enable revenue share reporting</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="adminRevenuePercent">Admin revenue share (%)</label>
                            <input type="number" id="adminRevenuePercent" step="0.01" min="0" max="100" name="admin_revenue_percent" value="{{ old('admin_revenue_percent', $adminRevenuePercent) }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="instructorRevenuePercent">Instructor revenue share (%)</label>
                            <input type="number" id="instructorRevenuePercent" step="0.01" min="0" max="100" name="instructor_revenue_percent" value="{{ old('instructor_revenue_percent', $instructorRevenuePercent) }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-12 d-flex justify-content-end">
                            <button class="btn btn-sm btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save finance settings</button>
                        </div>
                    </form>
                @else
                    <div class="small">
                        <div class="text-muted">Instructions</div>
                        <div class="fw-semibold iems-pre-line">{{ $paymentInstructions ?: '—' }}</div>
                        <div class="col-12"><div class="text-muted mt-3">Optional revenue sharing</div><div class="fw-semibold">{{ $revenueShareEnabled ? 'Enabled' : 'Disabled' }} @if ($revenueShareEnabled) &middot; admin {{ number_format($adminRevenuePercent, 1) }}% / instructor {{ number_format($instructorRevenuePercent, 1) }}% @endif</div></div>
                        <div class="text-muted mt-3">Finance office contact</div>
                        <div class="fw-semibold">{{ $paymentContact ?: '—' }}</div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="alert alert-light border small mb-0">
            <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Honest payment policy</div>
            <p class="mb-2">These instructions are informational only. Submitting a manual payment reference or initiating an online payment records a <strong>pending</strong> payment; the invoice balance changes only after a finance officer verifies it.</p>
            <p class="mb-0">Online gateway credentials are configured separately under Settings → Integrations by users with <code>integrations.manage</code>.</p>
        </div>
    </div>
</div>
@endsection
