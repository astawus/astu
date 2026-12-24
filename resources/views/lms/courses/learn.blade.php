@extends('layouts.app')

@section('title', 'Learn · '.$course->title)
@section('header', $course->title)
@section('subtitle', 'Learning space · '.$completedCount.' of '.$lessonCount.' lesson(s) completed')

@section('actions')
    <a href="{{ route('lms.courses.show', $course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Course overview</a>
    <a href="{{ route('lms.discussions.index', $course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Discussions</a>
@endsection

@section('content')
@if ($isStudent && $lessonCount > 0)
    <div class="card mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="fw-semibold small">Course progress</span>
                <span class="small text-muted">{{ $completedCount }} / {{ $lessonCount }} lessons</span>
            </div>
            @php($courseProgress = $lessonCount > 0 ? round($completedCount / $lessonCount * 100) : 0)
            @php($courseProgressWidth = (int) round(max(0, min(100, $courseProgress)) / 5) * 5)
            <div class="progress iems-progress-10">
                <div class="progress-bar bg-success iems-w-pct-{{ $courseProgressWidth }}" role="progressbar" aria-valuenow="{{ $courseProgress }}" aria-valuemin="0" aria-valuemax="100"></div>
            </div>
        </div>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-9">
        @forelse ($course->modules as $module)
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> {{ $module->title }}</div>
                <div class="card-body d-grid gap-3">
                    @forelse ($module->lessons as $lesson)
                        @include('lms.courses._lesson', ['lesson' => $lesson, 'progress' => $progress, 'packageAttempts' => $packageAttempts, 'isStudent' => $isStudent])
                    @empty
                        <div class="text-muted small">No lessons in this module yet.</div>
                    @endforelse
                </div>
            </div>
        @empty
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-collection-play me-1" aria-hidden="true"></i> Lessons</div>
                <div class="card-body d-grid gap-3">
                    @forelse ($course->lessons->whereNull('course_module_id') as $lesson)
                        @include('lms.courses._lesson', ['lesson' => $lesson, 'progress' => $progress, 'packageAttempts' => $packageAttempts, 'isStudent' => $isStudent])
                    @empty
                        <div class="empty-state"><i class="bi bi-collection-play" aria-hidden="true"></i>No lessons have been published for this course yet.</div>
                    @endforelse
                </div>
            </div>
        @endforelse
    </div>

    <div class="col-lg-3">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-journal-check me-1" aria-hidden="true"></i> Assignments</div>
            <div class="list-group list-group-flush">
                @forelse ($course->assignments as $assignment)
                    <a href="{{ route('lms.assignments.show', $assignment) }}" class="list-group-item list-group-item-action">
                        <div class="fw-semibold small">{{ $assignment->title }}</div>
                        <div class="small text-muted">{{ $assignment->due_at ? 'Due '.$assignment->due_at->format('d M Y') : 'No due date' }}</div>
                    </a>
                @empty
                    <div class="list-group-item small text-muted">No assignments.</div>
                @endforelse
            </div>
        </div>
        <div class="card">
            <div class="card-header"><i class="bi bi-patch-question me-1" aria-hidden="true"></i> Quizzes</div>
            <div class="list-group list-group-flush">
                @forelse ($course->quizzes as $quiz)
                    <a href="{{ route('lms.quizzes.show', $quiz) }}" class="list-group-item list-group-item-action">
                        <div class="fw-semibold small">{{ $quiz->title }}</div>
                        <div class="small text-muted">{{ $quiz->attempts_allowed }} attempt(s) · pass {{ (float) $quiz->pass_mark_percent }}%</div>
                    </a>
                @empty
                    <div class="list-group-item small text-muted">No quizzes.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
