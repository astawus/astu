@extends('layouts.app')

@section('title', 'Invoices')
@section('header', 'Invoices')
@section('subtitle', 'School fee, LMS and library fine invoices. Balances change only when a payment is verified.')

@section('actions')
    @can('finance.manage')
        <a href="{{ route('finance.fees.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-list-check me-1" aria-hidden="true"></i>Fee structure</a>
        <a href="{{ route('finance.invoices.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New invoice</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-cash-stack" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['billed'], 2) }}</div><div class="stat-label">Total billed (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['collected'], 2) }}</div><div class="stat-label">Verified payments (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-exclamation-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($stats['outstanding'], 2) }}</div><div class="stat-label">Outstanding (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $collectionRate !== null ? number_format($collectionRate, 1) . '%' : '—' }}</div><div class="stat-label">Collection rate</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3"><label class="form-label">Search</label><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Invoice, student name or number" aria-label="Search"></div>
            <div class="col-md-2">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">Any status</option>
                    @foreach (['unpaid', 'partial', 'paid', 'cancelled'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Category</label>
                <select name="category" class="form-select form-select-sm" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected(request('category') === $category)>{{ ucfirst(str_replace('_', ' ', $category)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Grade</label>
                <select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade">
                    <option value="">All grades</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}" @selected(request('grade_level_id') == $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
            <div class="col-md-1"><a href="{{ route('finance.invoices.index') }}" class="btn btn-sm btn-outline-secondary w-100">Clear</a></div>
        </form>
    </div>
</div>

<div class="card">
    @if ($canManage)
        <form method="POST" action="{{ route('finance.invoices.bulk') }}" data-bulk-form data-bulk-kind="invoices" data-confirm="Update the due date for the selected invoices?">
            @csrf
    @endif
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-receipt me-1" aria-hidden="true"></i> Invoice register</span>
        <div class="d-flex flex-wrap align-items-center gap-2">
            @if ($canManage)
                <span class="small text-muted" data-bulk-count aria-live="polite">0 selected</span>
                <div class="d-flex flex-wrap align-items-end gap-2">
                    <div>
                        <label class="form-label small mb-1" for="bulkInvoiceDueDate">Due date for selected</label>
                        <input type="date" id="bulkInvoiceDueDate" name="due_date" value="{{ old('due_date') }}" min="{{ today()->toDateString() }}" class="form-control form-control-sm" required aria-label="Due date for selected invoices">
                    </div>
                    <button type="submit" class="btn btn-sm btn-outline-primary" data-bulk-submit disabled>
                        <i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Update due date
                    </button>
                </div>
            @endif
            <span class="badge-soft blue">{{ $invoices->total() }}</span>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    @if ($canManage)
                        <th scope="col"><span class="visually-hidden">Select</span><input type="checkbox" class="form-check-input" data-bulk-select-all aria-label="Select all invoices"></th>
                    @endif
                    <th scope="col">Invoice</th><th scope="col">Student</th><th scope="col">Category</th><th scope="col" class="text-end">Amount</th><th scope="col" class="text-end">Paid</th><th scope="col" class="text-end">Balance</th><th scope="col">Due</th><th scope="col">Status</th><th scope="col" class="text-end"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($invoices as $invoice)
                    @php($eligibleForBulkDueDate = in_array($invoice->status, ['unpaid', 'partial'], true))
                    <tr>
                        @if ($canManage)
                            <td>
                                <input type="checkbox" class="form-check-input" name="invoice_ids[]" value="{{ $invoice->id }}" data-bulk-select aria-label="Select invoice {{ $invoice->invoice_number }}" @disabled(! $eligibleForBulkDueDate) @if (! $eligibleForBulkDueDate) title="Only unpaid or partially paid invoices can have their due date updated" @endif>
                            </td>
                        @endif
                        <td>
                            <code>{{ $invoice->invoice_number }}</code>
                            <div class="small text-muted">{{ $invoice->description }}</div>
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $invoice->student?->fullName() ?? '—' }}</div>
                            <small class="text-muted">{{ $invoice->student?->student_number }} · {{ $invoice->student?->activeEnrollment?->gradeLevel?->name }} {{ $invoice->student?->activeEnrollment?->section?->name }}</small>
                        </td>
                        <td><span class="badge-soft {{ $invoice->category === 'lms' ? 'purple' : ($invoice->category === 'library_fine' ? 'amber' : 'gray') }}">{{ ucfirst(str_replace('_', ' ', $invoice->category)) }}</span></td>
                        <td class="text-end">{{ number_format((float) $invoice->amount, 2) }}</td>
                        <td class="text-end text-success">{{ number_format((float) $invoice->amount_paid, 2) }}</td>
                        <td class="text-end {{ (float) $invoice->balance > 0 ? 'text-danger fw-semibold' : '' }}">{{ number_format((float) $invoice->balance, 2) }}</td>
                        <td class="small">{{ $invoice->due_date?->format('d M Y') ?? '—' }}</td>
                        <td>
                            <span class="badge-soft {{ ['paid' => 'green', 'partial' => 'amber', 'unpaid' => 'red', 'cancelled' => 'gray'][$invoice->status] ?? 'gray' }}">{{ ucfirst($invoice->status) }}</span>
                            @if ($invoice->payments_count > 0)
                                <div class="small text-muted">{{ $invoice->payments_count }} payment(s)</div>
                            @endif
                        </td>
                        <td class="text-end"><a href="{{ route('finance.invoices.show', $invoice) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $canManage ? 10 : 9 }}"><x-empty-state icon="receipt">No invoices match this filter. Generate invoices from the fee structure screen or create one manually.</x-empty-state></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($canManage)
        </form>
    @endif
    @if ($invoices->hasPages())
        <div class="card-body py-2">{{ $invoices->links() }}</div>
    @endif
</div>
@endsection
