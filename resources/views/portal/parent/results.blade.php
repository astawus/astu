@extends('layouts.app')

@section('title', 'Results · '.$student->fullName())
@section('header', $student->fullName().' — results')
@section('subtitle', ($year?->name ?? 'No academic year').' · '.($student->activeEnrollment?->gradeLevel?->name ?? '').' '.($student->activeEnrollment?->section?->name ?? ''))

@section('actions')
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('portal.parent.attendance', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Attendance</a>
    <a href="{{ route('portal.parent.report-card', array_filter(['student' => $student, 'academic_year_id' => $year?->id])) }}" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Download report card (PDF)</a>
@endsection

@section('content')
@include('portal.parent._nav', ['student' => $student])

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Academic year</label>
                <select name="academic_year_id" class="form-select form-select-sm" data-auto-submit aria-label="Academic year">
                    @forelse ($years as $item)
                        <option value="{{ $item->id }}" @selected($year?->id == $item->id)>{{ $item->name }}{{ $item->is_current ? ' (current)' : '' }}</option>
                    @empty
                        <option value="">No academic year</option>
                    @endforelse
                </select>
            </div>
            <div class="col-md-8 small text-muted">Published results only. Download the report card to share or print the selected academic year's results.</div>
        </form>
    </div>
</div>

@include('partials.pdf-exports', ['pdfExports' => $pdfExports])

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $annual['average'] !== null ? number_format($annual['average'], 2).'%' : '—' }}</div><div class="stat-label">Annual average</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-award" aria-hidden="true"></i></div><div><div class="stat-value">{{ $annual['grade']['grade'] ?? '—' }}</div><div class="stat-label">{{ $annual['grade']['remark'] ?? 'No grade' }}</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-journal-bookmark" aria-hidden="true"></i></div><div><div class="stat-value">{{ count($annual['rows']) }}</div><div class="stat-label">Subjects</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-calendar-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $attendanceRate !== null ? $attendanceRate.'%' : '—' }}</div><div class="stat-label">Attendance</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i> Published results</span>
        <span class="badge-soft blue">Rank {{ $rank['rank'] !== null ? $rank['rank'].' of '.$rank['total'] : '—' }} · Average {{ $annual['average'] !== null ? number_format($annual['average'], 2).' / 100' : '—' }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Subject</th><th scope="col" class="text-end">Obtained</th><th scope="col" class="text-end">Maximum</th><th scope="col" class="text-end">Percent</th><th scope="col">Grade</th><th scope="col">Remark</th></tr></thead>
            <tbody>
                @forelse ($annual['rows'] as $row)
                    <tr>
                        <td><div class="fw-semibold">{{ $row['subject_name'] }}</div><small class="text-muted">{{ $row['subject_code'] }}</small></td>
                        <td class="text-end">{{ number_format($row['obtained'], 2) }}</td>
                        <td class="text-end">{{ number_format($row['maximum'], 2) }}</td>
                        <td class="text-end fw-semibold">{{ $row['percentage'] !== null ? number_format($row['percentage'], 2).'%' : '—' }}</td>
                        <td>{{ $row['grade']['grade'] ?? '—' }}</td>
                        <td class="small text-muted">{{ $row['grade']['remark'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="clipboard-x">No published results for this academic year. Results appear after teachers' marks are approved and published.</x-empty-state></td></tr>
                @endforelse
            </tbody>
            @if ($annual['rows'] !== [])
                <tfoot><tr class="fw-semibold"><td>Total / average</td><td class="text-end">{{ number_format($annual['total_obtained'], 2) }}</td><td class="text-end">{{ number_format($annual['total_maximum'], 2) }}</td><td class="text-end">{{ $annual['average'] !== null ? number_format($annual['average'], 2).'%' : '—' }}</td><td>{{ $annual['grade']['grade'] ?? '—' }}</td><td>{{ $annual['grade']['remark'] ?? '—' }}</td></tr></tfoot>
            @endif
        </table>
    </div>
</div>

@if ($annual['rows'] !== [])
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i> Performance graph — subject percentages</div>
        <div class="card-body">
            @php
                $chartRows = $annual['rows'];
                $chartRowHeight = 34;
                $chartHeight = count($chartRows) * $chartRowHeight + 8;
                $chartLabelWidth = 150;
                $chartBarMax = 400;
                $chartSummary = collect($chartRows)->map(fn ($row) => $row['subject_name'].' '.($row['percentage'] !== null ? number_format($row['percentage'], 1).'%' : 'no marks'))->implode(', ');
            @endphp
            <div class="table-responsive">
                <svg viewBox="0 0 640 {{ $chartHeight }}" width="640" height="{{ $chartHeight }}" role="img" aria-label="Subject performance chart: {{ $chartSummary }}">
                    <title>Subject performance chart: {{ $chartSummary }}</title>
                    @foreach ($chartRows as $index => $row)
                        @php
                            $percentage = $row['percentage'] !== null ? max(0, min(100, (float) $row['percentage'])) : 0;
                            $barWidth = round($percentage / 100 * $chartBarMax, 1);
                            $barY = 8 + ($index * $chartRowHeight);
                            $barClass = $percentage >= 50 ? 'iems-svg-chart-good' : 'iems-svg-chart-bad';
                        @endphp
                        <text x="0" y="{{ $barY + 13 }}" font-size="12" class="iems-svg-chart-label">{{ \Illuminate\Support\Str::limit($row['subject_name'], 22) }}</text>
                        <rect x="{{ $chartLabelWidth }}" y="{{ $barY }}" width="{{ $chartBarMax }}" height="18" rx="3" class="iems-svg-chart-track"></rect>
                        @if ($row['percentage'] !== null)
                            <rect x="{{ $chartLabelWidth }}" y="{{ $barY }}" width="{{ $barWidth }}" height="18" rx="3" class="{{ $barClass }}"></rect>
                        @endif
                        <text x="632" y="{{ $barY + 13 }}" font-size="12" text-anchor="end" class="iems-svg-chart-label">{{ $row['percentage'] !== null ? number_format($row['percentage'], 1).'%' : '—' }}</text>
                    @endforeach
                </svg>
            </div>
            <p class="small text-muted mt-2 mb-0">Bars show each subject's published percentage for {{ $year?->name ?? 'the selected academic year' }}. Grades and marks are listed in the table above.</p>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-list-check me-1" aria-hidden="true"></i> Examination results breakdown</div>
        <div class="card-body">
            @foreach ($annual['rows'] as $row)
                <details class="mb-2">
                    <summary class="fw-semibold small">{{ $row['subject_name'] }} — {{ $row['percentage'] !== null ? number_format($row['percentage'], 2).'%' : '—' }}{{ isset($row['grade']['grade']) ? ' · '.$row['grade']['grade'] : '' }}</summary>
                    <div class="table-responsive mt-2">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">Exam</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">Date</th>
                                    <th scope="col" class="text-end">Obtained</th>
                                    <th scope="col" class="text-end">Maximum</th>
                                    <th scope="col" class="text-end">Percent</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($row['exams'] as $exam)
                                    <tr>
                                        <td class="small">{{ $exam['title'] }}</td>
                                        <td class="small text-capitalize">{{ str_replace('_', ' ', (string) $exam['type']) }}</td>
                                        <td class="small text-nowrap">{{ $exam['date']?->format('d M Y') ?? '—' }}</td>
                                        <td class="text-end small">{{ $exam['absent'] ? 'Absent' : ($exam['marks'] !== null ? number_format((float) $exam['marks'], 2) : '—') }}</td>
                                        <td class="text-end small">{{ number_format((float) $exam['max'], 2) }}</td>
                                        <td class="text-end small">{{ $exam['percentage'] !== null ? number_format((float) $exam['percentage'], 1).'%' : '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="small text-muted">No examination details published for this subject.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </details>
            @endforeach
        </div>
    </div>
@endif

@if ($terms->isNotEmpty())
    <div class="card">
        <div class="card-header"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i> Term summaries</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th scope="col">Term</th><th scope="col" class="text-end">Subjects</th><th scope="col" class="text-end">Average</th><th scope="col">Grade</th></tr></thead>
                <tbody>
                    @foreach ($terms as $term)
                        @php($summary = $termSummaries[$term->id] ?? null)
                        <tr>
                            <td>{{ $term->name }}</td>
                            <td class="text-end">{{ count($summary['rows'] ?? []) }}</td>
                            <td class="text-end fw-semibold">{{ isset($summary['average']) && $summary['average'] !== null ? number_format($summary['average'], 2).'%' : '—' }}</td>
                            <td>{{ $summary['grade']['grade'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
