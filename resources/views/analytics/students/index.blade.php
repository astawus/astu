@extends('layouts.app')

@section('title', 'Student performance monitoring')
@section('header', 'Student performance monitoring')
@section('subtitle', 'Individual academic, attendance, assignment, LMS and progression monitoring.')

@section('actions')
    <a href="{{ route('analytics.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-graph-up me-1" aria-hidden="true"></i>Analytics</a>
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="monitorSearch">Search</label>
                <input type="search" id="monitorSearch" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" aria-label="Search students" placeholder="Name or student number">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="monitorYear">Academic year</label>
                <select id="monitorYear" name="academic_year_id" class="form-select form-select-sm" aria-label="Academic year">
                    @foreach ($years as $item)
                        <option value="{{ $item->id }}" @selected($year?->id == $item->id)>{{ $item->name }}{{ $item->is_current ? ' (current)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="monitorGrade">Grade</label>
                <select id="monitorGrade" name="grade_level_id" class="form-select form-select-sm" aria-label="Grade">
                    <option value="">All grades</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}" @selected(($filters['grade_level_id'] ?? '') == $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="monitorSection">Section</label>
                <select id="monitorSection" name="section_id" class="form-select form-select-sm" aria-label="Section">
                    <option value="">All sections</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected(($filters['section_id'] ?? '') == $section->id)>{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="monitorStatus">Status</label>
                <select id="monitorStatus" name="status" class="form-select form-select-sm" aria-label="Student status">
                    <option value="">All statuses</option>
                    @foreach (['active' => 'Active', 'graduated' => 'Graduated', 'transferred' => 'Transferred', 'inactive' => 'Inactive'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-people me-1" aria-hidden="true"></i> Students</span>
        <span class="badge-soft blue">{{ $students->total() }} student(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <caption class="visually-hidden">Student performance monitoring list</caption>
            <thead>
                <tr>
                    <th scope="col">Student</th>
                    <th scope="col">Class</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Average ({{ $year?->name ?? 'no year' }})</th>
                    <th scope="col" class="text-end">Attendance</th>
                    <th scope="col" class="text-end">Monitoring</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($students as $student)
                    @php($average = $averages[$student->id] ?? null)
                    @php($attendance = $attendanceRates[$student->id] ?? null)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $student->fullName() }}</div>
                            <small class="text-muted">{{ $student->student_number }}</small>
                        </td>
                        <td class="small">{{ $student->activeEnrollment?->gradeLevel?->name ?? '-' }} {{ $student->activeEnrollment?->section?->name ?? '' }}</td>
                        <td><span class="badge-soft {{ $student->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($student->status) }}</span></td>
                        <td class="text-end">{{ $average !== null ? number_format($average, 1).'%' : '-' }}</td>
                        <td class="text-end">{{ $attendance !== null ? number_format($attendance, 1).'%' : '-' }}</td>
                        <td class="text-end">
                            <a href="{{ route('analytics.students.show', ['student' => $student, 'academic_year_id' => $year?->id]) }}" class="btn btn-sm btn-outline-primary">Open dashboard</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-people" aria-hidden="true"></i>No students match the selected filters.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($students->hasPages())
        <div class="card-body border-top">{{ $students->links() }}</div>
    @endif
</div>
@endsection
