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
@endsection
