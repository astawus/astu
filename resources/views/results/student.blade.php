@extends('layouts.app')

@section('title', 'Results · '.$student->fullName())
@section('header', $student->fullName())
@section('subtitle', ($student->activeEnrollment?->gradeLevel?->name ?? 'No grade').' '.($student->activeEnrollment?->section?->name ?? '').' · '.($year?->name ?? 'No academic year').' · Attendance '.($attendanceRate !== null ? $attendanceRate.'%' : 'not recorded'))

@section('actions')
    <a href="{{ route('students.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person me-1" aria-hidden="true"></i>Profile</a>
    @can('analytics.view')
        <a href="{{ route('analytics.students.show', ['student' => $student, 'academic_year_id' => $year?->id]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person-lines-fill me-1" aria-hidden="true"></i>Monitoring</a>
    @endcan
    <form method="POST" action="{{ route('results.pdf-exports.store', $student) }}" class="d-inline">
        @csrf
        <input type="hidden" name="type" value="{{ \App\Models\PdfExport::TYPE_REPORT_CARD }}">
        <input type="hidden" name="academic_year_id" value="{{ $year?->id }}">
        <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Report card PDF</button>
    </form>
    <form method="POST" action="{{ route('results.pdf-exports.store', $student) }}" class="d-inline">
        @csrf
        <input type="hidden" name="type" value="{{ \App\Models\PdfExport::TYPE_TRANSCRIPT }}">
        <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>Transcript PDF</button>
    </form>
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Academic year</label>
                <select name="academic_year_id" class="form-select form-select-sm" data-auto-submit aria-label="Academic year">
                    @foreach ($years as $item)
                        <option value="{{ $item->id }}" @selected($year?->id == $item->id)>{{ $item->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><a href="{{ route('results.index') }}" class="btn btn-sm btn-outline-secondary w-100">All students</a></div>
        </form>
    </div>
</div>

@include('partials.pdf-exports', ['pdfExports' => $pdfExports])

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-journal-bookmark" aria-hidden="true"></i></div><div><div class="stat-value">{{ count($annual['rows']) }}</div><div class="stat-label">Subjects with published results</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $annual['average'] !== null ? number_format($annual['average'], 2).'%' : '—' }}</div><div class="stat-label">Annual average</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-award" aria-hidden="true"></i></div><div><div class="stat-value">{{ $annual['grade']['grade'] ?? '—' }}</div><div class="stat-label">{{ $annual['grade']['remark'] ?? 'No grade' }}</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-calendar-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $attendanceRate !== null ? $attendanceRate.'%' : '—' }}</div><div class="stat-label">Attendance rate</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i> Annual results — {{ $year?->name }}</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Subject</th><th scope="col" class="text-end">Obtained</th><th scope="col" class="text-end">Maximum</th><th scope="col" class="text-end">Percentage</th><th scope="col">Grade</th><th scope="col">Assessments</th></tr></thead>
            <tbody>
                @forelse ($annual['rows'] as $row)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $row['subject_name'] }}</div>
                            <small class="text-muted">{{ $row['subject_code'] }}{{ $row['credit'] ? ' · '.$row['credit'].' credit' : '' }}</small>
                        </td>
                        <td class="text-end">{{ number_format($row['obtained'], 2) }}</td>
                        <td class="text-end">{{ number_format($row['maximum'], 2) }}</td>
                        <td class="text-end fw-semibold">{{ $row['percentage'] !== null ? number_format($row['percentage'], 2).'%' : '—' }}</td>
                        <td>
                            @if ($row['grade'])
                                <span class="badge-soft {{ ($row['percentage'] ?? 0) >= 50 ? 'green' : 'red' }}">{{ $row['grade']['grade'] }}</span>
                                <div class="small text-muted">{{ $row['grade']['remark'] }}</div>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            <button class="btn btn-sm btn-link p-0" data-bs-toggle="collapse" data-bs-target="#subject-{{ $row['subject']?->id ?? md5($row['subject_name']) }}">Show {{ count($row['exams']) }} exam(s)</button>
                        </td>
                    </tr>
                    <tr class="collapse" id="subject-{{ $row['subject']?->id ?? md5($row['subject_name']) }}">
                        <td colspan="6" class="bg-light">
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead><tr><th scope="col">Examination</th><th scope="col">Type</th><th scope="col">Date</th><th scope="col" class="text-end">Marks</th><th scope="col" class="text-end">Max</th><th scope="col" class="text-end">%</th></tr></thead>
                                    <tbody>
                                        @foreach ($row['exams'] as $examRow)
                                            <tr>
                                                <td>{{ $examRow['title'] }}</td>
                                                <td class="small">{{ ucfirst(str_replace('_', ' ', $examRow['type'])) }}</td>
                                                <td class="small">{{ $examRow['date']?->format('d M Y') ?? '—' }}</td>
                                                <td class="text-end">{{ $examRow['absent'] ? 'Absent' : number_format((float) $examRow['marks'], 2) }}</td>
                                                <td class="text-end">{{ number_format($examRow['max'], 2) }}</td>
                                                <td class="text-end">{{ $examRow['percentage'] !== null ? number_format($examRow['percentage'], 1).'%' : '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="clipboard-x">No published results for this academic year.</x-empty-state></td></tr>
                @endforelse
            </tbody>
            @if (! empty($annual['rows']))
                <tfoot>
                    <tr class="fw-semibold">
                        <td>Total</td>
                        <td class="text-end">{{ number_format($annual['total_obtained'], 2) }}</td>
                        <td class="text-end">{{ number_format($annual['total_maximum'], 2) }}</td>
                        <td class="text-end">{{ $annual['average'] !== null ? number_format($annual['average'], 2).'%' : '—' }}</td>
                        <td colspan="2">{{ $annual['grade']['grade'] ?? '—' }} {{ $annual['grade']['remark'] ?? '' }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

@if ($terms->isNotEmpty())
    <div class="card">
        <div class="card-header"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i> Term summaries</div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th scope="col">Term</th><th scope="col" class="text-end">Subjects</th><th scope="col" class="text-end">Obtained</th><th scope="col" class="text-end">Maximum</th><th scope="col" class="text-end">Average</th><th scope="col">Grade</th></tr></thead>
                <tbody>
                    @foreach ($terms as $term)
                        @php($termSummary = $termSummaries[$term->id] ?? null)
                        <tr>
                            <td class="fw-semibold">{{ $term->name }}</td>
                            <td class="text-end">{{ count($termSummary['rows'] ?? []) }}</td>
                            <td class="text-end">{{ number_format((float) ($termSummary['total_obtained'] ?? 0), 2) }}</td>
                            <td class="text-end">{{ number_format((float) ($termSummary['total_maximum'] ?? 0), 2) }}</td>
                            <td class="text-end fw-semibold">{{ isset($termSummary['average']) && $termSummary['average'] !== null ? number_format($termSummary['average'], 2).'%' : '—' }}</td>
                            <td>{{ $termSummary['grade']['grade'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
