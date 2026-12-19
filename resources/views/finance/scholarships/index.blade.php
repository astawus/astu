@extends('layouts.app')

@section('title', 'Scholarships')
@section('header', 'Scholarships')
@section('subtitle', 'Scholarships and fee discounts are recorded as administrative records. Invoices are not adjusted automatically.')

@section('actions')
    <a href="{{ route('finance.refunds.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Refunds</a>
    <a href="{{ route('finance.fees.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i>Fee structures</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-award" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['total'] }}</div><div class="stat-label">Scholarships recorded</div></div></div></div>
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['active'] }}</div><div class="stat-label">Active</div></div></div></div>
    <div class="col-sm-6 col-xl-4"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-pause-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['inactive'] }}</div><div class="stat-label">Inactive</div></div></div></div>
</div>

<div class="alert alert-light border small">
    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
    Scholarship records document entitlement for a student. They do not change invoices or payments; use fee structures or invoice adjustments through the normal finance workflow when a billed amount must change.
</div>

@can('finance.manage')
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Record a scholarship</div>
        <div class="card-body">
            <form method="POST" action="{{ route('finance.scholarships.store') }}" class="row g-2">
                @csrf
                <div class="col-md-4">
                    <label class="form-label">Student *</label>
                    <select name="student_id" class="form-select form-select-sm" required aria-label="Student">
                        <option value="">Select active student</option>
                        @foreach ($students as $student)
                            <option value="{{ $student->id }}" @selected(old('student_id') == $student->id)>{{ $student->fullName() }} ({{ $student->student_number }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Scholarship name *</label>
                    <input name="name" value="{{ old('name') }}" class="form-control form-control-sm" required maxlength="150" placeholder="e.g. Academic excellence award" aria-label="Scholarship name">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Discount type *</label>
                    <select name="discount_type" class="form-select form-select-sm" required aria-label="Discount type">
                        <option value="percent" @selected(old('discount_type') !== 'amount')>Percentage</option>
                        <option value="amount" @selected(old('discount_type') === 'amount')>Fixed amount (ETB)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Value *</label>
                    <input type="number" step="0.01" min="0.01" name="discount_value" value="{{ old('discount_value') }}" class="form-control form-control-sm" required aria-label="Value">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Fee type (optional)</label>
                    <select name="fee_type_id" class="form-select form-select-sm" aria-label="Fee type (optional)">
                        <option value="">All fee types</option>
                        @foreach ($feeTypes as $feeType)
                            <option value="{{ $feeType->id }}" @selected(old('fee_type_id') == $feeType->id)>{{ $feeType->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Academic year (optional)</label>
                    <select name="academic_year_id" class="form-select form-select-sm" aria-label="Academic year (optional)">
                        <option value="">All years</option>
                        @foreach ($years as $year)
                            <option value="{{ $year->id }}" @selected(old('academic_year_id') == $year->id)>{{ $year->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 d-grid align-self-end">
                    <button class="btn btn-sm btn-primary">Record scholarship</button>
                </div>
            </form>
        </div>
    </div>
@endcan

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label">Search</label><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Student or scholarship name" aria-label="Search"></div>
            <div class="col-md-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">Any status</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-award me-1" aria-hidden="true"></i> Scholarship records</span>
        <span class="badge-soft blue">{{ $scholarships->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Student</th><th scope="col">Scholarship</th><th scope="col">Discount</th><th scope="col">Fee type / year</th><th scope="col">Status</th><th scope="col">Recorded by</th><th scope="col" class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($scholarships as $scholarship)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $scholarship->student?->fullName() ?? '-' }}</div>
                            <small class="text-muted">{{ $scholarship->student?->student_number }}</small>
                        </td>
                        <td>{{ $scholarship->name }}</td>
                        <td class="fw-semibold">{{ $scholarship->discountLabel() }}</td>
                        <td class="small">
                            {{ $scholarship->feeType?->name ?? 'All fee types' }}
                            <div class="text-muted">{{ $scholarship->academicYear?->name ?? 'All years' }}</div>
                        </td>
                        <td><span class="badge-soft {{ $scholarship->is_active ? 'green' : 'gray' }}">{{ $scholarship->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="small">{{ $scholarship->approver?->name ?? '-' }}<div class="text-muted">{{ $scholarship->created_at?->format('d M Y') }}</div></td>
                        <td class="text-end">
                            @can('finance.manage')
                                <div class="d-flex gap-1 justify-content-end">
                                    <form method="POST" action="{{ route('finance.scholarships.toggle', $scholarship) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-secondary">{{ $scholarship->is_active ? 'Deactivate' : 'Activate' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('finance.scholarships.destroy', $scholarship) }}" data-confirm="Remove this scholarship record?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-award" aria-hidden="true"></i>No scholarships recorded yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($scholarships->hasPages())
        <div class="card-body py-2">{{ $scholarships->links() }}</div>
    @endif
</div>
@endsection
