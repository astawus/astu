@extends('layouts.app')

@section('title', 'Import guardians')
@section('header', 'Import guardians from CSV')
@section('subtitle', 'Link guardians to active students: upload, map columns, dry-run validation and confirm.')

@section('actions')
    <a href="{{ route('students.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to students</a>
    <a href="{{ route('students.guardians.import.template') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-filetype-csv me-1" aria-hidden="true"></i>CSV template</a>
@endsection

@section('content')
<div class="d-flex flex-wrap gap-2 mb-4">
    <span class="badge-soft {{ $stage === 'upload' ? 'blue' : 'green' }} px-3 py-2">1. Upload CSV</span>
    <span class="badge-soft {{ $stage === 'mapping' ? 'blue' : ($stage === 'preview' ? 'green' : 'gray') }} px-3 py-2">2. Map columns</span>
    <span class="badge-soft {{ $stage === 'preview' ? 'blue' : 'gray' }} px-3 py-2">3. Preview &amp; import</span>
</div>

@if ($stage === 'upload' || ! $token)
    <div class="card">
        <div class="card-header"><i class="bi bi-upload me-1" aria-hidden="true"></i> Upload guardians CSV file</div>
        <div class="card-body">
            <p class="small text-muted mb-3">
                Required fields: <code>student_number</code>, <code>full_name</code> and <code>phone</code>.
                Optional: <code>relationship</code> (defaults to <code>guardian</code>), <code>alt_phone</code>,
                <code>email</code>, <code>address</code>, <code>language</code>, <code>preferred_channel</code>
                (<code>sms</code>/<code>email</code>/<code>both</code>, defaults to <code>sms</code>),
                <code>is_primary</code> and <code>is_emergency</code> (<code>yes</code>/<code>no</code> or <code>1</code>/<code>0</code>).
                Each row links one guardian to an active student in this school. Existing guardians with the same
                phone number are reused rather than duplicated. Imported guardians are not phone-verified automatically.
                Rows are validated with a dry-run preview before anything is saved.
            </p>

            <form method="POST" action="{{ route('students.guardians.import.analyze') }}" enctype="multipart/form-data">
                @csrf
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label">CSV file *</label>
                        <input type="file" name="file" accept=".csv,text/csv" class="form-control" required aria-label="CSV file">
                        <div class="form-text">UTF-8 CSV up to 4 MB. First row must be a header row.</div>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button class="btn btn-primary w-100"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>Analyze CSV</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@elseif ($stage === 'mapping')
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Map CSV columns</span>
            <span class="badge-soft blue">Guardians</span>
        </div>
        <div class="card-body">
            <p class="small text-muted">
                Match each CSV column to a guardian field. Required fields are marked with *.
                Leave unused columns as <strong>Ignore</strong>.
            </p>

            <form method="POST" action="{{ route('students.guardians.import.preview') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="table-responsive">
                    <table class="table align-middle mb-3">
                        <thead>
                            <tr><th scope="col">CSV column</th><th scope="col">Sample values</th><th scope="col" class="iems-minw-260">Map to field</th></tr>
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
                    <a href="{{ route('students.guardians.import.form') }}" class="btn btn-outline-secondary">Upload a different CSV</a>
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
            <a href="{{ route('students.guardians.import.errors', $token) }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-download me-1" aria-hidden="true"></i>Download error report
            </a>
        </div>
    @endif

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-table me-1" aria-hidden="true"></i> Dry-run preview</span>
            <span class="badge-soft blue">Guardians</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead>
                    <tr><th scope="col">Row</th><th scope="col">Student</th><th scope="col">Guardian</th><th scope="col">Contact</th><th scope="col">Status</th><th scope="col">Validation</th></tr>
                </thead>
                <tbody>
                    @forelse ($preview['sample'] as $row)
                        <tr>
                            <td>{{ $row['row'] }}</td>
                            <td>
                                <div>{{ $row['student_name'] ?: ($row['student_number'] ?: '—') }}</div>
                                @if ($row['student_number'])
                                    <small class="text-muted">{{ $row['student_number'] }}</small>
                                @endif
                            </td>
                            <td>
                                <div>{{ $row['full_name'] ?: '—' }}</div>
                                <small class="text-muted">{{ $row['relationship'] ?: 'guardian' }}</small>
                            </td>
                            <td class="small">
                                <div>{{ $row['phone'] ?: '—' }}</div>
                                @if ($row['email'])
                                    <small class="text-muted">{{ $row['email'] }}</small>
                                @endif
                            </td>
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
                        <tr><td colspan="6"><div class="empty-state"><i class="bi bi-table" aria-hidden="true"></i>No data rows found in this CSV.</div></td></tr>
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
                <form method="POST" action="{{ route('students.guardians.import.confirm') }}" data-confirm="Import {{ $preview['valid'] }} guardian link(s)?">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button class="btn btn-primary"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Import {{ $preview['valid'] }} valid guardian link(s)</button>
                </form>
            @else
                <span class="text-danger small align-self-center">No valid rows to import. Fix the CSV or mapping and upload again.</span>
            @endif
            <a href="{{ route('students.guardians.import.form') }}" class="btn btn-outline-secondary">Upload a different CSV</a>
        </div>
    </div>
@else
    <div class="alert alert-warning">This import preview is no longer available. <a href="{{ route('students.guardians.import.form') }}">Start a new import</a>.</div>
@endif
@endsection
