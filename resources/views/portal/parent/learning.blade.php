@extends('layouts.app')

@section('title', 'Learning engagement · '.$student->fullName())
@section('header', $student->fullName().' — learning engagement')
@section('subtitle', 'LMS engagement summaries computed from the child\'s recorded lessons, assignments, quizzes and learning packages.')

@section('actions')
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('portal.parent.assignments', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-journal-text me-1" aria-hidden="true"></i>Assignments</a>
@endsection

@section('content')
@include('portal.parent._nav', ['student' => $student])

@php($totals = $learningSummary['totals'])

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-collection-play" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['courses'] }}</div><div class="stat-label">Enrolled courses</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['lesson_rate'] !== null ? number_format($totals['lesson_rate'], 1).'%' : '—' }}</div><div class="stat-label">{{ $totals['lessons_completed'] }} / {{ $totals['lessons_total'] }} lessons completed</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-journal-text" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['assignment_rate'] !== null ? number_format($totals['assignment_rate'], 1).'%' : '—' }}</div><div class="stat-label">{{ $totals['assignments_submitted'] }} / {{ $totals['assignments_total'] }} assignments submitted</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-patch-question" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totals['quizzes_attempted'] }} / {{ $totals['quizzes_total'] }}</div><div class="stat-label">Quizzes attempted</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-graph-up-arrow me-1" aria-hidden="true"></i> Engagement by course</span>
        <span class="badge-soft blue">{{ count($learningSummary['rows']) }} enrolments</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Course</th>
                    <th scope="col">Instructor</th>
                    <th scope="col">Lesson completion</th>
                    <th scope="col">Assignments</th>
                    <th scope="col">Quizzes</th>
                    <th scope="col">Packages</th>
                    <th scope="col">Last activity</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($learningSummary['rows'] as $row)
                    @php($lessonWidth = $row['lesson_rate'] !== null ? (int) round(max(0, min(100, $row['lesson_rate'])) / 5) * 5 : null)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $row['course']->title }}</div>
                            <div class="small text-muted">{{ $row['course']->code }}{{ $row['enrollment']->enrolled_at ? ' · enrolled '.$row['enrollment']->enrolled_at->format('d M Y') : '' }}</div>
                        </td>
                        <td class="small">{{ $row['course']->instructor?->fullName() ?? '—' }}</td>
                        <td class="small">
                            <div>{{ $row['lessons_completed'] }} / {{ $row['lessons_total'] }} lessons</div>
                            @if ($row['lesson_rate'] !== null)
                                <div class="progress iems-progress-8 mt-1 iems-w-110" role="progressbar" aria-valuenow="{{ number_format($row['lesson_rate'], 1) }}" aria-valuemin="0" aria-valuemax="100" aria-label="Lesson completion for {{ $row['course']->title }}">
                                    <div class="progress-bar iems-w-pct-{{ $lessonWidth }}"></div>
                                </div>
                                <div class="text-muted mt-1">{{ number_format($row['lesson_rate'], 1) }}%</div>
                            @else
                                <div class="text-muted">No published lessons</div>
                            @endif
                        </td>
                        <td class="small">
                            <div>{{ $row['assignments_submitted'] }} / {{ $row['assignments_total'] }} submitted</div>
                            <div class="text-muted">{{ $row['assignment_rate'] !== null ? number_format($row['assignment_rate'], 1).'%' : 'No published assignments' }}</div>
                        </td>
                        <td class="small">
                            <div>{{ $row['quizzes_attempted'] }} / {{ $row['quizzes_total'] }} attempted</div>
                            <div class="text-muted">Average {{ $row['quiz_average'] !== null ? number_format($row['quiz_average'], 1).'%' : '—' }}</div>
                        </td>
                        <td class="small">
                            <div>{{ $row['packages_completed'] }} / {{ $row['packages_total'] }} completed</div>
                        </td>
                        <td class="small text-nowrap">{{ $row['last_activity_at']?->format('d M Y H:i') ?? 'No activity recorded' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-collection-play" aria-hidden="true"></i>The child is not enrolled in any LMS course yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<p class="small text-muted mb-0">Engagement is based on activity stored in the platform. E-library material downloads are tracked only as aggregate download counts, so individual material views are not shown.</p>
@endsection
