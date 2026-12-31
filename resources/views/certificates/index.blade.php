@extends('layouts.app')

@section('title', 'Certificates')
@section('header', 'Certificates')
@section('subtitle', 'Issue verifiable certificates and manage issued records.')

@section('actions')
    <span class="badge-soft blue align-self-center">{{ $stats['total'] }} issued · {{ $stats['this_year'] }} this year</span>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-lg-4">
        @can('certificates.issue')
            <div class="card">
                <div class="card-header"><i class="bi bi-patch-plus me-1" aria-hidden="true"></i> Issue certificate</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('certificates.store') }}" class="row g-3">
                        @csrf
                        <div class="col-12">
                            <label class="form-label">Student *</label>
                            <select name="student_id" class="form-select form-select-sm" required aria-label="Student">
                                <option value="">Select student…</option>
                                @foreach ($students as $student)
                                    <option value="{{ $student->id }}" @selected(old('student_id') == $student->id)>{{ $student->fullName() }} ({{ $student->student_number }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Certificate type *</label>
                            <select name="type" class="form-select form-select-sm" required aria-label="Certificate type">
                                @foreach ($types as $value => $label)
                                    <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Title (optional override)</label>
                            <input name="title" value="{{ old('title') }}" class="form-control form-control-sm" maxlength="150" placeholder="Defaults to certificate type" aria-label="Title (optional override)">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Academic year</label>
                            <select name="academic_year_id" class="form-select form-select-sm" aria-label="Academic year">
                                <option value="">Not specified</option>
                                @foreach ($years as $year)
                                    <option value="{{ $year->id }}" @selected(old('academic_year_id') == $year->id)>{{ $year->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Remarks</label>
                            <textarea name="remarks" rows="2" class="form-control form-control-sm" maxlength="500" placeholder="Optional remarks included on the certificate" aria-label="Remarks">{{ old('remarks') }}</textarea>
                        </div>
                        <div class="col-12 small text-muted">
                            Promotion certificates automatically include the student's recorded promotion decision, published subject grades and average out of 100.
                        </div>
                        <div class="col-12 d-grid">
                            <button class="btn btn-primary"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Issue certificate</button>
                        </div>
                    </form>
                </div>
            </div>
        @endcan
    </div>

    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-2 align-items-end">
                    <div class="col-md-5"><label class="form-label">Search</label><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Student name, title or verification number" aria-label="Search"></div>
                    <div class="col-md-3">
                        <label class="form-label">Type</label>
                        <select name="type" class="form-select form-select-sm" aria-label="Type">
                            <option value="">All types</option>
                            @foreach ($types as $value => $label)
                                <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
                    <div class="col-md-2"><a href="{{ route('certificates.index') }}" class="btn btn-sm btn-outline-secondary w-100">Reset</a></div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-patch-check me-1" aria-hidden="true"></i> Issued certificates</span>
                <span class="badge-soft blue">{{ $certificates->total() }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th scope="col">Verification number</th><th scope="col">Student</th><th scope="col">Type</th><th scope="col">Issued</th><th scope="col" class="text-end"></th></tr></thead>
                    <tbody>
                        @forelse ($certificates as $certificate)
                            <tr>
                                <td><code>{{ $certificate->verification_number }}</code></td>
                                <td>
                                    <div class="fw-semibold">{{ $certificate->student?->fullName() ?? '—' }}</div>
                                    <small class="text-muted">{{ $certificate->student?->student_number }}</small>
                                </td>
                                <td>
                                    <span class="badge-soft blue">{{ ucfirst($certificate->type) }}</span>
                                    <div class="small text-muted">{{ $certificate->title }}</div>
                                </td>
                                <td class="small">
                                    {{ $certificate->issued_at?->format('d M Y') }}
                                    <div class="text-muted">{{ $certificate->academicYear?->name }}</div>
                                </td>
                                <td class="text-end"><a href="{{ route('certificates.show', $certificate) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty-state icon="patch-check">No certificates issued yet.</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($certificates->hasPages())
                <div class="card-body py-2">{{ $certificates->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
