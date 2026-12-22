@extends('layouts.app')

@section('title', 'Import marks — '.$exam->title)
@section('header', 'Import marks from CSV')
@section('subtitle', $exam->title.' · '.$exam->subject?->name.' · '.$exam->gradeLevel?->name.' '.$exam->section?->name.' · Max '.(float) $exam->max_marks)

@section('actions')
    <a href="{{ route('exams.show', $exam) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to exam</a>
    <a href="{{ route('exams.marks.import.template', $exam) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-filetype-csv me-1" aria-hidden="true"></i>CSV template</a>
@endsection

@section('content')
<div class="d-flex flex-wrap gap-2 mb-4">
    <span class="badge-soft {{ $stage === 'upload' ? 'blue' : 'green' }} px-3 py-2">1. Upload CSV</span>
    <span class="badge-soft {{ $stage === 'mapping' ? 'blue' : ($stage === 'preview' ? 'green' : 'gray') }} px-3 py-2">2. Map columns</span>
    <span class="badge-soft {{ $stage === 'preview' ? 'blue' : 'gray' }} px-3 py-2">3. Preview &amp; import</span>
</div>

@if ($stage === 'upload' || ! $token)
    <div class="card">
        <div class="card-header"><i class="bi bi-upload me-1" aria-hidden="true"></i> Upload marks CSV file</div>
        <div class="card-body">
            <p class="small text-muted mb-3">
                Identify each active student in this exam's section by <code>student_number</code> or
                <code>roll_number</code>, then provide either <code>marks_obtained</code> (0–{{ (float) $exam->max_marks }})
                or <code>absent</code> (<code>yes</code>/<code>no</code> or <code>1</code>/<code>0</code>). Optional:
                <code>remarks</code> (up to 255 characters). Existing mark records for a student are updated; new rows are created.
                Rows are validated with a dry-run preview before anything is saved.
            </p>

            <form method="POST" action="{{ route('exams.marks.import.analyze', $exam) }}" enctype="multipart/form-data">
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
            <span class="badge-soft blue">{{ $exam->title }}</span>
        </div>
        <div class="card-body">
            <p class="small text-muted">
                Match each CSV column to a mark field. At least one of <strong>Student number</strong> or
                <strong>Roll number</strong> is required, and at least one of <strong>Marks obtained</strong> or
                <strong>Absent</strong>. Leave unused columns as <strong>Ignore</strong>.
            </p>

            <form method="POST" action="{{ route('exams.marks.import.preview', $exam) }}">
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
                    <a href="{{ route('exams.marks.import.form', $exam) }}" class="btn btn-outline-secondary">Upload a different CSV</a>
                    <button class="btn btn-primary"><i class="bi bi-clipboard-check me-1" aria-hidden="true"></i>Preview import (no marks saved)</button>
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
            <a href="{{ route('exams.marks.import.errors', [$exam, $token]) }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-download me-1" aria-hidden="true"></i>Download error report
            </a>
        </div>
    @endif

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-table me-1" aria-hidden="true"></i> Dry-run preview</span>
            <span class="badge-soft blue">{{ $exam->title }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead>
                    <tr><th scope="col">Row</th><th scope="col">Student</th><th scope="col">Marks / absent</th><th scope="col">Status</th><th scope="col">Validation</th></tr>
                </thead>
                <tbody>
                    @forelse ($preview['sample'] as $row)
                        <tr>
                            <td>{{ $row['row'] }}</td>
                            <td>
                                <div>{{ $row['student_name'] ?: ($row['student_number'] ?: ($row['roll_number'] ?: '—')) }}</div>
                                @if ($row['student_number'] || $row['roll_number'])
                                    <small class="text-muted">{{ $row['student_number'] }}@if ($row['roll_number']) · Roll {{ $row['roll_number'] }}@endif</small>
                                @endif
                            </td>
                            <td>
                                {{ $row['absent'] !== '' ? 'Absent: '.$row['absent'] : '' }}
                                {{ $row['marks_obtained'] !== '' ? 'Marks: '.$row['marks_obtained'] : '' }}
                                @if ($row['absent'] === '' && $row['marks_obtained'] === '')—@endif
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
                        <tr><td colspan="5"><div class="empty-state"><i class="bi bi-table" aria-hidden="true"></i>No data rows found in this CSV.</div></td></tr>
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
                <form method="POST" action="{{ route('exams.marks.import.confirm', $exam) }}" data-confirm="Import {{ $preview['valid'] }} mark row(s) into {{ $exam->title }}?">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button class="btn btn-primary"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Import {{ $preview['valid'] }} valid mark row(s)</button>
                </form>
            @else
                <span class="text-danger small align-self-center">No valid rows to import. Fix the CSV or mapping and upload again.</span>
            @endif
            <a href="{{ route('exams.marks.import.form', $exam) }}" class="btn btn-outline-secondary">Upload a different CSV</a>
        </div>
    </div>
@else
    <div class="alert alert-warning">This import preview is no longer available. <a href="{{ route('exams.marks.import.form', $exam) }}">Start a new import</a>.</div>
@endif
@endsection
