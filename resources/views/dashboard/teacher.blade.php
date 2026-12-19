@extends('layouts.app')

@section('title', 'Teacher dashboard')
@section('header', 'Welcome, '.$teacher->fullName())
@section('subtitle', 'Your assignments, classes, examinations and courses.')

@section('actions')
    @can('attendance.mark')
        <a href="{{ route('attendance.mark') }}" class="btn btn-sm btn-primary"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Mark attendance</a>
    @endcan
    @can('exams.create')
        <a href="{{ route('exams.create') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-journal-plus me-1" aria-hidden="true"></i>New examination</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-diagram-3" aria-hidden="true"></i></div>
            <div><div class="stat-value">{{ $assignments->count() }}</div><div class="stat-label">Subject assignments</div></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-people" aria-hidden="true"></i></div>
            <div><div class="stat-value">{{ $students }}</div><div class="stat-label">Students in your sections</div></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-journal-check" aria-hidden="true"></i></div>
            <div><div class="stat-value">{{ $attendanceToday }}</div><div class="stat-label">Registers marked today</div></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon purple"><i class="bi bi-collection-play" aria-hidden="true"></i></div>
            <div><div class="stat-value">{{ $courses->count() }}</div><div class="stat-label">Courses you teach</div></div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Teaching assignments</div>
            <div class="list-group list-group-flush">
                @forelse ($assignments as $assignment)
                    <div class="list-group-item">
                        <div class="fw-semibold small">{{ $assignment->subject?->name }}</div>
                        <small class="text-muted">{{ $assignment->gradeLevel?->name }} · Section {{ $assignment->section?->name }}</small>
                    </div>
                @empty
                    <div class="list-group-item"><div class="empty-state"><i class="bi bi-inbox" aria-hidden="true"></i>No teaching assignments yet.</div></div>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-collection-play me-1" aria-hidden="true"></i> Your courses</div>
            <div class="list-group list-group-flush">
                @forelse ($courses as $course)
                    <a href="{{ route('lms.courses.show', $course) }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                        <span>{{ $course->title }}</span>
                        <span class="badge-soft blue">{{ $course->enrollments_count }} enrolled</span>
                    </a>
                @empty
                    <div class="list-group-item"><div class="empty-state"><i class="bi bi-collection" aria-hidden="true"></i>No courses yet.</div></div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-journal-text me-1" aria-hidden="true"></i> Examinations in your sections</span>
                <a href="{{ route('exams.index') }}" class="btn btn-sm btn-outline-secondary">All examinations</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th scope="col">Exam</th><th scope="col">Class</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col"></th></tr></thead>
                    <tbody>
                        @forelse ($exams as $exam)
                            <tr>
                                <td>
                                    <a href="{{ route('exams.show', $exam) }}" class="fw-semibold text-decoration-none">{{ $exam->title }}</a>
                                    <div class="small text-muted">{{ $exam->subject?->name }}</div>
                                </td>
                                <td>{{ $exam->gradeLevel?->name }} {{ $exam->section?->name }}</td>
                                <td><span class="badge-soft gray">{{ ucfirst(str_replace('_', ' ', $exam->type)) }}</span></td>
                                <td>
                                    @include('exams._status', ['exam' => $exam])
                                </td>
                                <td class="text-end"><a href="{{ route('exams.show', $exam) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty-state"><i class="bi bi-journal-x" aria-hidden="true"></i>No examinations created yet.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
