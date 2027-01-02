@extends('layouts.app')

@section('title', 'Import students')
@section('header', 'Import students from CSV or Excel')
@section('subtitle', 'Upload a CSV or XLSX file, map columns, dry-run validation and confirm.')

@section('actions')
    <a href="{{ route('students.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to students</a>
    <a href="{{ route('students.import.template') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-filetype-csv me-1" aria-hidden="true"></i>CSV template</a>
    <a href="{{ route('students.import.template', ['format' => 'xlsx']) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Excel template</a>
@endsection

@section('content')
<div class="d-flex flex-wrap gap-2 mb-4">
    <span class="badge-soft {{ $stage === 'upload' ? 'blue' : 'green' }} px-3 py-2">1. Upload file</span>
    <span class="badge-soft {{ $stage === 'mapping' ? 'blue' : ($stage === 'preview' ? 'green' : 'gray') }} px-3 py-2">2. Map columns</span>
    <span class="badge-soft {{ $stage === 'preview' ? 'blue' : 'gray' }} px-3 py-2">3. Preview &amp; import</span>
</div>

@if ($stage === 'upload' || ! $token)
    <div class="card">
        <div class="card-header"><i class="bi bi-upload me-1" aria-hidden="true"></i> Upload CSV or Excel file</div>
        <div class="card-body">
            <p class="small text-muted mb-3">
                Required fields: <code>first_name</code>, <code>last_name</code>, <code>gender</code> and <code>grade</code>.
                Optional: <code>middle_name</code>, <code>date_of_birth</code>, <code>section</code>,
                <code>admission_category</code>, <code>roll_number</code>, <code>guardian_name</code>,
                <code>guardian_phone</code>, <code>guardian_relationship</code>, <code>registration_number</code>.
                You can upload UTF-8 CSV or modern Excel <code>.xlsx</code> workbooks and ignore columns such as
                Student ID or Status during mapping.
            </p>

            <form method="POST" action="{{ route('students.import.analyze') }}" enctype="multipart/form-data">
                @csrf
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Academic year *</label>
                        <select name="academic_year_id" class="form-select" required aria-label="Academic year">
                            @foreach ($years as $year)
                                <option value="{{ $year->id }}" @selected((string) old('academic_year_id') === (string) $year->id)>
                                    {{ $year->name }}{{ $year->is_current ? ' (current)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">CSV or Excel file *</label>
                        <input type="file" name="file" accept=".csv,.txt,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="form-control" required aria-label="CSV or Excel file">
                        <div class="form-text">UTF-8 CSV or XLSX up to 4 MB. First row must be a header row.</div>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button class="btn btn-primary w-100"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>Analyze file</button>
                    </div>
                </div>
            </form>

            @if ($years->isEmpty())
                <div class="alert alert-warning mt-3 mb-0">Create an academic year before importing students.</div>
            @endif
        </div>
    </div>
@elseif ($stage === 'mapping')
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Map columns</span>
            <span class="badge-soft blue">{{ $academicYear?->name }}</span>
        </div>
        <div class="card-body">
            <p class="small text-muted">
                Match each column to a student field. Required fields are marked with *.
                Leave unused columns as <strong>Ignore</strong>.
            </p>

            <form method="POST" action="{{ route('students.import.preview') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="table-responsive">
                    <table class="table align-middle mb-3">
                        <thead>
                            <tr><th scope="col">Column</th><th scope="col">Sample values</th><th scope="col" class="iems-minw-260">Map to field</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($headers as $index => $header)
                                @php($selected = old('mapping.'.$index, $mapping[$index] ?? null))
                                <tr>
                                    <td><code>{{ $header }}</code></td>
                                    <td class="small text-muted">
                                        @php($samples = array_filter(array_map(fn ($row) => $row[$index] ?? '', $sampleRows), fn ($value) => $value !== ''))
                                        {{ $samples !== [] ? implode(' · ', array_slice(array_values($samples), 0, 3)) : '—' }}
                                    </td>
                                    <td>
                                        <select name="mapping[{{ $index }}]" class="form-select form-select-sm" aria-label="Import field for column {{ $header }}">
                                            <option value="">Ignore</option>
                                            @foreach ($fields as $field => $label)
                                                <option value="{{ $field }}" @selected($selected === $field)>
                                                    {{ $label }}{{ in_array($field, $requiredFields, true) ? ' *' : '' }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('students.import.form') }}" class="btn btn-outline-secondary">Upload a different file</a>
                    <button class="btn btn-primary"><i class="bi bi-clipboard-check me-1" aria-hidden="true"></i>Preview import (no records saved)</button>
                </div>
            </form>
        </div>
    </div>
@elseif ($stage === 'preview' && $preview)
    <div class="row g-3 mb-4">
        <div class="col-sm-4">
            <div class="stat-card"><div class="stat-icon blue"><i class="bi bi-list-ol" aria-hidden="true"></i></div><div><div class="stat-value">{{ $preview['total'] }}</div><div class="stat-label">Rows in file</div></div></div>
        </div>
        <div class="col-sm-4">
            <div class="stat-card"><div class="stat-icon green"><i class="bi bi-check-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $preview['valid'] }}</div><div class="stat-label">Valid rows</div></div></div>
        </div>
        <div class="col-sm-4">
            <div class="stat-card"><div class="stat-icon red"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $preview['invalid'] }}</div><div class="stat-label">Rows with errors</div></div></div>
        </div>
    </div>

    @if ($preview['invalid'] > 0)
        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                {{ $preview['invalid'] }} row(s) failed validation. Only valid rows will be imported; failed rows are skipped.
            </div>
            <a href="{{ route('students.import.errors', $token) }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-download me-1" aria-hidden="true"></i>Download error report
            </a>
        </div>
    @endif

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-table me-1" aria-hidden="true"></i> Dry-run preview</span>
            <span class="badge-soft blue">{{ $academicYear?->name }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead>
                    <tr><th scope="col">Row</th><th scope="col">Name</th><th scope="col">Grade / section</th><th scope="col">Status</th><th scope="col">Validation</th></tr>
                </thead>
                <tbody>
                    @forelse ($preview['sample'] as $row)
                        <tr>
                            <td>{{ $row['row'] }}</td>
                            <td>{{ trim($row['first_name'].' '.$row['last_name']) ?: '—' }}</td>
                            <td>{{ $row['grade'] ?: '—' }} <span class="text-muted">{{ $row['section'] }}</span></td>
                            <td>
                                <span class="badge-soft {{ $row['status'] === 'valid' ? 'green' : 'red' }}">
                                    {{ $row['status'] === 'valid' ? 'Ready' : 'Error' }}
                                </span>
                            </td>
                            <td class="small {{ $row['status'] === 'valid' ? 'text-muted' : 'text-danger' }}">
                                {{ $row['status'] === 'valid' ? 'Will be imported' : implode(' ', $row['messages']) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty-state icon="table">No data rows found in this file.</x-empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($preview['total'] > count($preview['sample']))
            <div class="card-body py-2 small text-muted">
                Showing the first {{ count($preview['sample']) }} of {{ $preview['total'] }} row(s). Counts above cover the whole file.
            </div>
        @endif
        <div class="card-body d-flex flex-wrap gap-2 border-top">
            @if ($preview['valid'] > 0)
                <form method="POST" action="{{ route('students.import.confirm') }}" data-confirm="Import {{ $preview['valid'] }} valid student record(s)?">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button class="btn btn-primary"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Import {{ $preview['valid'] }} valid student(s)</button>
                </form>
            @else
                <span class="text-danger small align-self-center">No valid rows to import. Fix the file or mapping and upload again.</span>
            @endif
            <a href="{{ route('students.import.form') }}" class="btn btn-outline-secondary">Upload a different file</a>
        </div>
    </div>
@else
    <div class="alert alert-warning">This import preview is no longer available. <a href="{{ route('students.import.form') }}">Start a new import</a>.</div>
@endif
@endsection
