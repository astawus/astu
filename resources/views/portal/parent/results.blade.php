@extends('layouts.app')

@section('title', 'Results · '.$student->fullName())
@section('header', $student->fullName().' — results')
@section('subtitle', ($year?->name ?? 'No academic year').' · '.($student->activeEnrollment?->gradeLevel?->name ?? '').' '.($student->activeEnrollment?->section?->name ?? ''))

@section('actions')
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('portal.parent.attendance', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Attendance</a>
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
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $annual['average'] !== null ? number_format($annual['average'], 2).'%' : '—' }}</div><div class="stat-label">Annual average</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-award" aria-hidden="true"></i></div><div><div class="stat-value">{{ $annual['grade']['grade'] ?? '—' }}</div><div class="stat-label">{{ $annual['grade']['remark'] ?? 'No grade' }}</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-journal-bookmark" aria-hidden="true"></i></div><div><div class="stat-value">{{ count($annual['rows']) }}</div><div class="stat-label">Subjects</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-calendar-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $attendanceRate !== null ? $attendanceRate.'%' : '—' }}</div><div class="stat-label">Attendance</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i> Published results</div>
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
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-clipboard-x" aria-hidden="true"></i>No published results for this academic year.</div></td></tr>
                @endforelse
            </tbody>
            @if ($annual['rows'] !== [])
                <tfoot><tr class="fw-semibold"><td>Total / average</td><td class="text-end">{{ number_format($annual['total_obtained'], 2) }}</td><td class="text-end">{{ number_format($annual['total_maximum'], 2) }}</td><td class="text-end">{{ $annual['average'] !== null ? number_format($annual['average'], 2).'%' : '—' }}</td><td>{{ $annual['grade']['grade'] ?? '—' }}</td><td>{{ $annual['grade']['remark'] ?? '—' }}</td></tr></tfoot>
            @endif
        </table>
    </div>
</div>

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
