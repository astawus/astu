@extends('layouts.app')

@section('title', 'New invoice')
@section('header', 'New invoice')
@section('subtitle', 'Create a school fee, LMS access fee or other invoice for a student.')

@section('actions')
    <a href="{{ route('finance.invoices.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ route('finance.invoices.store') }}" class="mx-auto iems-maxw-900">
    @csrf
    <div class="card">
        <div class="card-header"><i class="bi bi-receipt me-1" aria-hidden="true"></i> Invoice details</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Student *</label>
                    <select name="student_id" class="form-select" required aria-label="Student">
                        <option value="">Select student…</option>
                        @foreach ($students as $student)
                            <option value="{{ $student->id }}" @selected(old('student_id') == $student->id)>{{ $student->fullName() }} ({{ $student->student_number }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Category *</label>
                    <select name="category" class="form-select" required aria-label="Category">
                        @foreach ($categories as $category)
                            <option value="{{ $category }}" @selected(old('category', 'school_fees') === $category)>{{ ucfirst(str_replace('_', ' ', $category)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Academic year</label>
                    <select name="academic_year_id" class="form-select" aria-label="Academic year">
                        <option value="">Not linked</option>
                        @foreach ($years as $year)
                            <option value="{{ $year->id }}" @selected(old('academic_year_id', $years->firstWhere('is_current', true)?->id) == $year->id)>{{ $year->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Fee structure (optional)</label>
                    <select name="fee_structure_id" class="form-select" aria-label="Fee structure (optional)">
                        <option value="">None / custom amount</option>
                        @foreach ($structures as $structure)
                            <option value="{{ $structure->id }}" @selected(old('fee_structure_id') == $structure->id)>{{ $structure->name }} — {{ number_format((float) $structure->amount, 2) }} ETB{{ $structure->gradeLevel ? ' ('.$structure->gradeLevel->name.')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Description *</label>
                    <input name="description" value="{{ old('description') }}" class="form-control" required maxlength="200" placeholder="e.g. Grade 9 tuition — Term 1" aria-label="Description">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Amount (ETB) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" class="form-control" required aria-label="Amount (ETB)">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Due date</label>
                    <input type="date" name="due_date" value="{{ old('due_date', now()->addDays(14)->toDateString()) }}" class="form-control" aria-label="Due date">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Period start</label>
                    <input type="date" name="period_start" value="{{ old('period_start') }}" class="form-control" aria-label="Period start">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Period end</label>
                    <input type="date" name="period_end" value="{{ old('period_end') }}" class="form-control" aria-label="Period end">
                </div>
                <div class="col-12">
                    <div class="alert alert-light border small mb-0">
                        <i class="bi bi-info-circle me-1" aria-hidden="true"></i> Payments are always recorded as <strong>pending</strong>. A finance officer with verification permission must verify them before the invoice balance changes. LMS access is unlocked only by a verified LMS invoice.
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('finance.invoices.index') }}" class="btn btn-sm btn-outline-secondary">Cancel</a>
            <button class="btn btn-sm btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Create invoice</button>
        </div>
    </div>
</form>
@endsection
