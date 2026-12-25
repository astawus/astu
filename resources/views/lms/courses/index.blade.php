@extends('layouts.app')

@section('title', 'Courses')
@section('header', 'Learning management')
@section('subtitle', 'Course catalogue, enrolment and learning materials.')

@section('actions')
    @can('lms.view')
        <a href="{{ route('lms.library.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-book me-1" aria-hidden="true"></i>E-library</a>
    @endcan
    @can('lms.manage')
        <a href="{{ route('lms.categories.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-tags me-1" aria-hidden="true"></i>Categories</a>
    @endcan
    @if ($canCreate)
        <a href="{{ route('lms.courses.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New course</a>
    @endif
@endsection

@section('content')
@if ($student && $hasPaidLmsFee === false)
    <div class="alert alert-warning small">
        <i class="bi bi-lock me-1" aria-hidden="true"></i> Your LMS access fee is not yet verified, so paid courses are locked. Free courses remain available. Pay the LMS invoice from the finance section or your student portal to unlock paid enrolment.
    </div>
@endif

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label">Search</label><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Title, code or description" aria-label="Search"></div>
            <div class="col-md-2">
                <label class="form-label">Category</label>
                <select name="category_id" class="form-select form-select-sm" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>{{ $category->title }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Type</label>
                <select name="type" class="form-select form-select-sm" aria-label="Type">
                    <option value="">Any type</option>
                    @foreach ($types as $type)
                        <option value="{{ $type }}" @selected(request('type') === $type)>{{ ucfirst($type) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">Any status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="row g-4">
    @forelse ($courses as $course)
        @php($enrolled = $student && isset($enrollments[$course->id]))
        <div class="col-md-6 col-xl-4">
            <div class="card h-100">
                <div class="card-body d-flex flex-column">
                    @php($statusColor = match ($course->status) { 'published' => 'green', 'pending' => 'amber', default => 'gray' })
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <span class="badge-soft {{ $statusColor }}">{{ ucfirst($course->status) }}</span>
                        <span class="badge-soft {{ $course->is_free ? 'blue' : 'purple' }}">{{ $course->is_free || (float) $course->price <= 0 ? 'Free' : number_format((float) $course->price, 2).' ETB' }}</span>
                    </div>
                    <h6 class="mb-1"><a href="{{ route('lms.courses.show', $course) }}" class="text-decoration-none">{{ $course->title }}</a></h6>
                    <div class="small text-muted mb-2"><code>{{ $course->code }}</code> · {{ ucfirst($course->course_type) }}{{ $course->gradeLevel ? ' · '.$course->gradeLevel->name : '' }}{{ $course->category ? ' · '.$course->category->title : '' }}</div>
                    <p class="small text-muted flex-grow-1">{{ \Illuminate\Support\Str::limit($course->description ?? 'No description provided.', 140) }}</p>
                    <div class="d-flex flex-wrap gap-2 small text-muted mb-3">
                        <span><i class="bi bi-collection-play me-1" aria-hidden="true"></i>{{ $course->lessons_count }} lesson(s)</span>
                        <span><i class="bi bi-people me-1" aria-hidden="true"></i>{{ $course->enrollments_count }} enrolled</span>
                        <span><i class="bi bi-journal-check me-1" aria-hidden="true"></i>{{ $course->assignments_count + $course->quizzes_count }} assessment(s)</span>
                    </div>
                    <div class="mt-auto d-flex gap-2">
                        <a href="{{ route('lms.courses.show', $course) }}" class="btn btn-sm btn-outline-primary flex-grow-1">Open</a>
                        @if ($enrolled)
                            <a href="{{ route('lms.courses.learn', $course) }}" class="btn btn-sm btn-success flex-grow-1">Continue</a>
                        @endif
                    </div>
                </div>
                <div class="card-footer small text-muted">
                    Instructor: {{ $course->instructor?->fullName() ?? 'Unassigned' }}
                </div>
            </div>
        </div>
    @empty
        <div class="col-12"><div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-collection-play" aria-hidden="true"></i>No courses match this filter.@if ($canCreate) Create the first course to get started.@endif</div></div></div></div>
    @endforelse
</div>

@if ($courses->hasPages())
    <div class="mt-4">{{ $courses->links() }}</div>
@endif
@endsection
