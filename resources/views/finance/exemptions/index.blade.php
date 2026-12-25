@extends('layouts.app')

@section('title', 'Fee exemptions')
@section('header', 'Fee exemptions')
@section('subtitle', 'Institutional exemptions from LMS access fees, optional course fees or school fees. Exemptions affect new billing and access decisions; existing invoices are never altered retroactively.')

@section('actions')
    <a href="{{ route('finance.fees.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i>Fee structures</a>
    <a href="{{ route('finance.scholarships.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-award me-1" aria-hidden="true"></i>Scholarships</a>
    <a href="{{ route('finance.reports') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart me-1" aria-hidden="true"></i>Reports</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="alert alert-light border small">
    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
    Compulsory school-provided educational materials are never blocked when an optional LMS access fee is unpaid. Exemptions recorded here apply to future invoices and access decisions, and are limited to {{ $school->name }}.
</div>

@if ($canManage)
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-shield-slash me-1" aria-hidden="true"></i> Record an exemption</div>
        <div class="card-body">
            <form method="POST" action="{{ route('finance.exemptions.store') }}" class="row g-2">
                @csrf
                <div class="col-md-4">
                    <label class="form-label" for="exemptionStudent">Student *</label>
                    <select id="exemptionStudent" name="student_id" class="form-select form-select-sm" required>
                        <option value="">Select active student</option>
                        @foreach ($students as $student)
                            <option value="{{ $student->id }}" @selected(old('student_id') == $student->id)>{{ $student->fullName() }} ({{ $student->student_number }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="exemptionYear">Academic year</label>
                    <select id="exemptionYear" name="academic_year_id" class="form-select form-select-sm">
                        <option value="">All years</option>
                        @foreach ($years as $year)
                            <option value="{{ $year->id }}" @selected(old('academic_year_id') == $year->id)>{{ $year->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="exemptionCategory">Fee category *</label>
                    <select id="exemptionCategory" name="fee_category" class="form-select form-select-sm" required>
                        @foreach ($categories as $category)
                            <option value="{{ $category }}" @selected(old('fee_category', 'lms_access') === $category)>{{ ucfirst(str_replace('_', ' ', $category)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="exemptionValidFrom">Valid from</label>
                    <input type="date" id="exemptionValidFrom" name="valid_from" value="{{ old('valid_from') }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="exemptionValidTo">Valid to</label>
                    <input type="date" id="exemptionValidTo" name="valid_to" value="{{ old('valid_to') }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="exemptionReason">Reason *</label>
                    <input id="exemptionReason" name="reason" value="{{ old('reason') }}" class="form-control form-control-sm" required maxlength="500" placeholder="e.g. Staff ward, scholarship waiver, hardship">
                </div>
                <div class="col-12 d-grid">
                    <button class="btn btn-sm btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Record exemption</button>
                </div>
            </form>
        </div>
    </div>
@endif

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-list-check me-1" aria-hidden="true"></i> Recorded exemptions</span>
        <span class="badge-soft blue">{{ $exemptions->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Student</th>
                    <th scope="col">Category</th>
                    <th scope="col">Reason</th>
                    <th scope="col">Year / validity</th>
                    <th scope="col">Status</th>
                    <th scope="col">Approved by</th>
                    <th scope="col" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($exemptions as $exemption)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $exemption->student?->fullName() ?? 'Removed student' }}</div>
                            <small class="text-muted">{{ $exemption->student?->student_number }}</small>
                        </td>
                        <td class="text-capitalize small">{{ str_replace('_', ' ', $exemption->fee_category) }}</td>
                        <td class="small">{{ $exemption->reason }}</td>
                        <td class="small">
                            {{ $exemption->academicYear?->name ?? 'All years' }}
                            <div class="text-muted">
                                {{ $exemption->valid_from?->format('d M Y') ?? 'Any start' }} to {{ $exemption->valid_to?->format('d M Y') ?? 'No end' }}
                            </div>
                        </td>
                        <td><span class="badge-soft {{ $exemption->is_active ? 'green' : 'gray' }}">{{ $exemption->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="small">{{ $exemption->approver?->name ?? '-' }}<div class="text-muted">{{ $exemption->created_at?->format('d M Y') }}</div></td>
                        <td class="text-end">
                            @if ($canManage)
                                <div class="d-flex flex-wrap gap-1 justify-content-end">
                                    <form method="POST" action="{{ route('finance.exemptions.toggle', $exemption) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-secondary">{{ $exemption->is_active ? 'Deactivate' : 'Activate' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('finance.exemptions.destroy', $exemption) }}" data-confirm="Delete this fee exemption? Existing invoices are not changed.">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                </div>
                            @else
                                <span class="small text-muted">View only</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-shield-slash" aria-hidden="true"></i>No fee exemptions have been recorded for this school.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($exemptions->hasPages())
        <div class="card-footer">{{ $exemptions->links() }}</div>
    @endif
</div>
@endsection
