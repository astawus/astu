@extends('layouts.app')

@section('title', 'Results')
@section('header', 'Results')
@section('subtitle', 'Published examination results by academic year and term.')

@section('actions')
    @php
        $exportQuery = array_filter([
            'academic_year_id' => $yearId,
            'academic_term_id' => $termId,
            'grade_level_id' => request('grade_level_id'),
            'section_id' => request('section_id'),
            'q' => request('q'),
        ], fn ($value) => filled($value));
    @endphp
    <a href="{{ route('results.roster.export', array_merge($exportQuery, ['format' => 'xlsx'])) }}" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Export Excel</a>
    <a href="{{ route('results.roster.export', array_merge($exportQuery, ['format' => 'pdf'])) }}" class="btn btn-sm btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Export PDF</a>
    <a href="{{ route('attendance.reports') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Attendance</a>
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label">Academic year</label>
                <select name="academic_year_id" class="form-select form-select-sm" aria-label="Academic year">
                    @foreach ($years as $year)
                        <option value="{{ $year->id }}" @selected($yearId == $year->id)>{{ $year->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Term</label>
                <select name="academic_term_id" class="form-select form-select-sm" aria-label="Term">
                    <option value="">Full year</option>
                    @foreach ($terms as $term)
                        <option value="{{ $term->id }}" @selected($termId == $term->id)>{{ $term->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Grade</label>
                <select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade">
                    <option value="">All grades</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}" @selected(request('grade_level_id') == $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Section</label>
                <select name="section_id" class="form-select form-select-sm" aria-label="Section">
                    <option value="">All sections</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected(request('section_id') == $section->id)>{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Search</label>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Name or number" aria-label="Search">
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Apply</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i> Student results</span>
        <span class="badge-soft blue">{{ $students->total() }} student(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th scope="col">Student</th><th scope="col">Class</th><th scope="col" class="text-end">Subjects</th><th scope="col" class="text-end">Obtained</th><th scope="col" class="text-end">Maximum</th><th scope="col" class="text-end">Average (/100)</th><th scope="col" class="text-end">Rank</th><th scope="col">Grade</th><th scope="col" class="text-end"></th></tr>
            </thead>
            <tbody>
                @forelse ($students as $student)
                    @php($summary = $summaries[$student->id] ?? null)
                    <tr>
                        <td>
                            <a href="{{ route('results.student', $student) }}" class="fw-semibold text-decoration-none">{{ $student->fullName() }}</a>
                            <div class="small text-muted">{{ $student->student_number }}</div>
                        </td>
                        <td class="small">{{ $student->activeEnrollment?->gradeLevel?->name }} {{ $student->activeEnrollment?->section?->name }}</td>
                        <td class="text-end">{{ count($summary['rows'] ?? []) }}</td>
                        <td class="text-end">{{ number_format((float) ($summary['total_obtained'] ?? 0), 2) }}</td>
                        <td class="text-end">{{ number_format((float) ($summary['total_maximum'] ?? 0), 2) }}</td>
                        <td class="text-end fw-semibold">{{ isset($summary['average']) && $summary['average'] !== null ? number_format($summary['average'], 2).'%' : '—' }}</td>
                        <td class="text-end">
                            @php($rank = $ranks[$student->id] ?? null)
                            {{ $rank && $rank['rank'] !== null ? $rank['rank'].' / '.$rank['total'] : '—' }}
                        </td>
                        <td>
                            @if (! empty($summary['grade']))
                                <span class="badge-soft {{ $summary['average'] >= 50 ? 'green' : 'red' }}">{{ $summary['grade']['grade'] }}</span>
                            @else
                                <span class="badge-soft gray">—</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <a href="{{ route('results.student', ['student' => $student, 'academic_year_id' => $yearId, 'academic_term_id' => $termId]) }}" class="btn btn-sm btn-outline-primary">Open</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty-state icon="clipboard-x">No students match this filter.</x-empty-state></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($students->hasPages())
        <div class="card-body py-2">{{ $students->links() }}</div>
    @endif
</div>
@endsection
