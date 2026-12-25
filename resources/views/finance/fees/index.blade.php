@extends('layouts.app')

@section('title', 'Fee structure')
@section('header', 'Fee structure')
@section('subtitle', 'School fees are separate from the LMS access fee. The LMS fee is configured in school settings and currently defaults to ' . number_format($lmsFee, 2) . ' ETB.')

@section('actions')
    <a href="{{ route('finance.invoices.index') }}" class="btn btn-sm btn-primary"><i class="bi bi-receipt me-1" aria-hidden="true"></i>Invoices</a>
    <a href="{{ route('finance.invoices.create') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New invoice</a>
    <a href="{{ route('finance.exemptions.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-shield-slash me-1" aria-hidden="true"></i>Exemptions</a>
    <a href="{{ route('finance.reports') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart me-1" aria-hidden="true"></i>Reports</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-cash-stack" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($summary['billed'], 2) }}</div><div class="stat-label">School fees billed (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($summary['collected'], 2) }}</div><div class="stat-label">Verified collections (ETB)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-receipt" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['invoices'] }}</div><div class="stat-label">School fee invoices</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-hourglass-split" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['pending_payments'] }}</div><div class="stat-label">Payments awaiting verification</div></div></div></div>
</div>

<div class="row g-3 mb-4 small">
    <div class="col-md-4"><div class="border rounded p-3 bg-white"><div class="text-muted">LMS access fees (separate)</div><div class="fw-semibold">{{ number_format($summary['lms_billed'], 2) }} ETB billed / {{ number_format($summary['lms_collected'], 2) }} ETB verified</div></div></div>
    <div class="col-md-4"><div class="border rounded p-3 bg-white"><div class="text-muted">Optional course fees (separate)</div><div class="fw-semibold">{{ number_format($summary['optional_billed'], 2) }} ETB billed / {{ number_format($summary['optional_collected'], 2) }} ETB verified</div></div></div>
    <div class="col-md-4"><div class="border rounded p-3 bg-white"><div class="text-muted">Fee exemptions</div><div class="fw-semibold"><a href="{{ route('finance.exemptions.index') }}">Manage institutional exemptions</a></div></div></div>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        @can('finance.manage')
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-tags me-1" aria-hidden="true"></i> Fee types</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('finance.fee-types.store') }}" class="row g-2 mb-3">
                        @csrf
                        <div class="col-md-5"><label class="form-label">Name *</label><input name="name" value="{{ old('name') }}" class="form-control form-control-sm" required maxlength="100" aria-label="Name"></div>
                        <div class="col-md-3"><label class="form-label">Code *</label><input name="code" value="{{ old('code') }}" class="form-control form-control-sm" required maxlength="40" placeholder="TUIT" aria-label="Code"></div>
                        <div class="col-md-4">
                            <label class="form-label">Category *</label>
                            <select name="category" class="form-select form-select-sm" required aria-label="Category">
                                @foreach ($categories as $category)
                                    <option value="{{ $category }}" @selected(old('category') === $category)>{{ ucfirst(str_replace('_', ' ', $category)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 d-grid"><button class="btn btn-sm btn-outline-primary">Add fee type</button></div>
                    </form>
                    <div class="list-group list-group-flush">
                        @forelse ($feeTypes as $type)
                            <div class="list-group-item px-0">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="fw-semibold small">{{ $type->name }} <code class="text-muted">{{ $type->code }}</code> @if (! $type->is_active)<span class="badge-soft amber">Inactive</span>@endif</div>
                                        <small class="text-muted text-capitalize">{{ str_replace('_', ' ', $type->category) }}</small>
                                    </div>
                                    <span class="badge-soft gray">{{ $type->structures_count }} structure(s)</span>
                                </div>
                                <details class="mt-2">
                                    <summary class="small text-primary">Edit / delete</summary>
                                    <form method="POST" action="{{ route('finance.fee-types.update', $type) }}" class="row g-2 mt-1">
                                        @csrf @method('PUT')
                                        <div class="col-md-5"><input name="name" value="{{ $type->name }}" class="form-control form-control-sm" required maxlength="100" aria-label="Fee type name"></div>
                                        <div class="col-md-3"><input name="code" value="{{ $type->code }}" class="form-control form-control-sm" required maxlength="40" aria-label="Fee type code"></div>
                                        <div class="col-md-4">
                                            <select name="category" class="form-select form-select-sm" required aria-label="Fee type category">
                                                @foreach ($categories as $category)
                                                    <option value="{{ $category }}" @selected($type->category === $category)>{{ ucfirst(str_replace('_', ' ', $category)) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-8 d-flex align-items-center"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="feeTypeActive{{ $type->id }}" @checked($type->is_active)><label class="form-check-label small" for="feeTypeActive{{ $type->id }}">Active</label></div></div>
                                        <div class="col-md-4 d-grid"><button class="btn btn-sm btn-outline-primary">Save type</button></div>
                                    </form>
                                    <form method="POST" action="{{ route('finance.fee-types.destroy', $type) }}" class="mt-2" data-confirm="Delete this fee type?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" @disabled($type->structures_count > 0)>Delete fee type</button>
                                        @if ($type->structures_count > 0)<span class="small text-muted ms-1">Remove its structures first.</span>@endif
                                    </form>
                                </details>
                            </div>
                        @empty
                            <div class="empty-state"><i class="bi bi-tags" aria-hidden="true"></i>No fee types yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Add fee structure</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('finance.fee-structures.store') }}" class="row g-2">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label">Fee type *</label>
                            <select name="fee_type_id" class="form-select form-select-sm" required aria-label="Fee type">
                                <option value="">Select type…</option>
                                @foreach ($feeTypes as $type)
                                    <option value="{{ $type->id }}" @selected(old('fee_type_id') == $type->id)>{{ $type->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Academic year *</label>
                            <select name="academic_year_id" class="form-select form-select-sm" required aria-label="Academic year">
                                @foreach ($years as $item)
                                    <option value="{{ $item->id }}" @selected(old('academic_year_id', $year?->id) == $item->id)>{{ $item->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Grade (blank = all)</label>
                            <select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade (blank = all)">
                                <option value="">All grades</option>
                                @foreach ($grades as $grade)
                                    <option value="{{ $grade->id }}" @selected(old('grade_level_id') == $grade->id)>{{ $grade->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6"><label class="form-label">Name *</label><input name="name" value="{{ old('name') }}" class="form-control form-control-sm" required maxlength="150" placeholder="Grade 9 tuition — Semester 1" aria-label="Name"></div>
                        <div class="col-md-4"><label class="form-label">Amount (ETB) *</label><input type="number" step="0.01" min="0" name="amount" value="{{ old('amount') }}" class="form-control form-control-sm" required aria-label="Amount (ETB)"></div>
                        <div class="col-md-4">
                            <label class="form-label">Billing *</label>
                            <select name="billing_period" class="form-select form-select-sm" required aria-label="Billing">
                                @foreach (['once' => 'Once', 'monthly' => 'Monthly', 'termly' => 'Termly', 'annual' => 'Annual'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('billing_period', 'termly') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label">Due date</label><input type="date" name="due_date" value="{{ old('due_date') }}" class="form-control form-control-sm" aria-label="Due date"></div>
                        <div class="col-md-4"><label class="form-label">Effective date</label><input type="date" name="effective_date" value="{{ old('effective_date') }}" class="form-control form-control-sm" aria-label="Effective date"><div class="form-text">Blank bills immediately; a future date holds billing until then.</div></div>
                        <div class="col-12 d-grid"><button class="btn btn-sm btn-primary">Add structure</button></div>
                    </form>
                </div>
            </div>
        @endcan
    </div>

    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><i class="bi bi-list-check me-1" aria-hidden="true"></i> Fee structures</span>
                <form method="GET" class="d-flex gap-2 align-items-center">
                    <select name="academic_year_id" class="form-select form-select-sm" data-auto-submit aria-label="Academic year">
                        @foreach ($years as $item)
                            <option value="{{ $item->id }}" @selected($year?->id == $item->id)>{{ $item->name }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th scope="col">Structure</th><th scope="col">Category</th><th scope="col">Grade</th><th scope="col" class="text-end">Amount</th><th scope="col">Billing</th><th scope="col">Actions</th></tr></thead>
                    <tbody>
                        @forelse ($structures as $structure)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $structure->name }} @if (! $structure->is_active)<span class="badge-soft amber">Inactive</span>@endif</div>
                                    <small class="text-muted">{{ $structure->feeType?->name }}</small>
                                </td>
                                <td class="text-capitalize small">{{ str_replace('_', ' ', $structure->feeType?->category ?? '—') }}</td>
                                <td class="small">{{ $structure->gradeLevel?->name ?? 'All grades' }}</td>
                                <td class="text-end fw-semibold">{{ number_format((float) $structure->amount, 2) }} {{ $structure->currency }}</td>
                                <td class="small text-capitalize">{{ $structure->billing_period }}@if ($structure->effective_date)<div class="text-muted">Effective {{ $structure->effective_date->format('d M Y') }}</div>@endif</td>
                                <td class="small iems-minw-170">
                                    @can('finance.manage')
                                        <details>
                                            <summary class="text-primary">Edit / delete</summary>
                                            <form method="POST" action="{{ route('finance.fee-structures.update', $structure) }}" class="row g-2 mt-1">
                                                @csrf @method('PUT')
                                                <div class="col-12">
                                                    <select name="fee_type_id" class="form-select form-select-sm" required aria-label="Fee type">
                                                        @foreach ($feeTypes as $type)
                                                            <option value="{{ $type->id }}" @selected($structure->fee_type_id == $type->id)>{{ $type->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-12">
                                                    <select name="academic_year_id" class="form-select form-select-sm" required aria-label="Academic year">
                                                        @foreach ($years as $item)
                                                            <option value="{{ $item->id }}" @selected($structure->academic_year_id == $item->id)>{{ $item->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-12">
                                                    <select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade level">
                                                        <option value="">All grades</option>
                                                        @foreach ($grades as $grade)
                                                            <option value="{{ $grade->id }}" @selected($structure->grade_level_id == $grade->id)>{{ $grade->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-12"><input name="name" value="{{ $structure->name }}" class="form-control form-control-sm" required maxlength="150" aria-label="Structure name"></div>
                                                <div class="col-6"><input type="number" step="0.01" min="0" name="amount" value="{{ (float) $structure->amount }}" class="form-control form-control-sm" required aria-label="Amount"></div>
                                                <div class="col-6">
                                                    <select name="billing_period" class="form-select form-select-sm" required aria-label="Billing period">
                                                        @foreach (['once' => 'Once', 'monthly' => 'Monthly', 'termly' => 'Termly', 'annual' => 'Annual'] as $value => $label)
                                                            <option value="{{ $value }}" @selected($structure->billing_period === $value)>{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-12"><input type="date" name="due_date" value="{{ $structure->due_date?->toDateString() }}" class="form-control form-control-sm" aria-label="Due date"></div>
                                                <div class="col-12"><input type="date" name="effective_date" value="{{ $structure->effective_date?->toDateString() }}" class="form-control form-control-sm" aria-label="Effective date"></div>
                                                <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="feeStructureActive{{ $structure->id }}" @checked($structure->is_active)><label class="form-check-label small" for="feeStructureActive{{ $structure->id }}">Active</label></div></div>
                                                <div class="col-12 d-grid"><button class="btn btn-sm btn-outline-primary">Save structure</button></div>
                                            </form>
                                            <form method="POST" action="{{ route('finance.fee-structures.destroy', $structure) }}" class="mt-2" data-confirm="Delete this fee structure?">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger">Delete structure</button>
                                            </form>
                                        </details>
                                    @else
                                        <span class="text-muted">View only</span>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><div class="empty-state"><i class="bi bi-list-check" aria-hidden="true"></i>No fee structures for this academic year.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @can('finance.manage')
            <div class="card mt-4">
                <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <div class="fw-semibold">Generate invoices from structures</div>
                        <div class="small text-muted">Creates one invoice per active student for each structure matching their grade. Existing invoices are skipped.</div>
                    </div>
                    <form method="POST" action="{{ route('finance.invoices.generate') }}" data-confirm="Generate invoices for all matching active students?">
                        @csrf
                        <input type="hidden" name="academic_year_id" value="{{ $year?->id }}">
                        <button class="btn btn-sm btn-primary" @disabled(! $year)><i class="bi bi-lightning-charge me-1" aria-hidden="true"></i>Generate invoices</button>
                    </form>
                </div>
            </div>
        @endcan
    </div>
</div>
@endsection
