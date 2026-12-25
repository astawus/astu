@extends('layouts.app')

@section('title', $course->title)
@section('header', $course->title)
@section('subtitle', $course->code.' · '.ucfirst($course->course_type).' · '.ucfirst($course->status).($course->gradeLevel ? ' · '.$course->gradeLevel->name : '').' · '.($course->is_free || (float) $course->price <= 0 ? 'Free' : number_format((float) $course->price, 2).' ETB'))

@section('actions')
    <a href="{{ route('lms.courses.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Courses</a>
    <a href="{{ route('lms.discussions.index', $course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Discussions</a>
    @if ($enrollment)
        <a href="{{ route('lms.courses.learn', $course) }}" class="btn btn-sm btn-success"><i class="bi bi-play-circle me-1" aria-hidden="true"></i>Go to learning</a>
    @endif
    @if ($canManage && in_array($course->status, ['draft', 'archived'], true))
        <form method="POST" action="{{ route('lms.courses.submit', $course) }}">
            @csrf
            <button class="btn btn-sm btn-primary"><i class="bi bi-send-check me-1" aria-hidden="true"></i>Submit for publication</button>
        </form>
    @endif
    @if ($course->status === 'published')
        @can('lms.courses.publish')
            <form method="POST" action="{{ route('lms.courses.unpublish', $course) }}" data-confirm="Unpublish and archive this course?">
                @csrf
                <button class="btn btn-sm btn-outline-warning"><i class="bi bi-archive me-1" aria-hidden="true"></i>Unpublish</button>
            </form>
        @endcan
    @endif
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

@if ($certificate)
    <div class="alert alert-success small">
        <i class="bi bi-patch-check me-1" aria-hidden="true"></i>Course completed! Certificate <strong>{{ $certificate->certificate_number }}</strong> was issued on {{ $certificate->issued_at?->format('d M Y') }}. Verification code: <code>{{ $certificate->verification_code }}</code>.
        <a href="{{ route('lms.course-certificates.show', $certificate) }}" class="btn btn-sm btn-outline-success ms-2">View certificate</a>
        <a href="{{ route('public.verify', $certificate->certificate_number) }}" class="btn btn-sm btn-outline-secondary ms-1" target="_blank" rel="noopener">Public verification</a>
    </div>
@endif

@if ($course->status !== 'pending' && $course->publication_note)
    <div class="alert alert-warning small">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i><strong>Publication review note:</strong> {{ $course->publication_note }}
    </div>
@endif

@if ($course->status === 'pending')
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i> Publication approval</div>
        <div class="card-body">
            <p class="small mb-2">This course is awaiting publication approval. Review the content before publishing.</p>
            <div class="small text-muted mb-3">
                Submitted {{ $course->submitted_at?->format('d M Y H:i') ?? '—' }}{{ $course->submitter ? ' by '.$course->submitter->name : '' }}.
            </div>
            @can('lms.courses.publish')
                <form method="POST" action="{{ route('lms.courses.approve', $course) }}" class="mb-3">
                    @csrf
                    <button class="btn btn-sm btn-success"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>Approve and publish</button>
                </form>
                <form method="POST" action="{{ route('lms.courses.reject', $course) }}">
                    @csrf
                    <label class="form-label" for="publicationNote">Return to draft note *</label>
                    <textarea name="note" id="publicationNote" rows="2" class="form-control form-control-sm" required maxlength="1000" aria-label="Return to draft note">{{ old('note') }}</textarea>
                    <button class="btn btn-sm btn-outline-danger mt-2"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Return to draft</button>
                </form>
            @else
                <div class="alert alert-warning small mb-0">An academic director, principal or school administrator must review and approve this course before it can be published.</div>
            @endcan
        </div>
    </div>
@endif

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-info-circle me-1" aria-hidden="true"></i> About this course</div>
            <div class="card-body">
                <p class="mb-3">{{ $course->description ?: 'No description has been provided for this course.' }}</p>
                <div class="row g-3 small">
                    <div class="col-md-4"><div class="text-muted">Category</div><div class="fw-semibold">{{ $course->category?->title ?? '—' }}</div></div>
                    <div class="col-md-4"><div class="text-muted">Subject</div><div class="fw-semibold">{{ $course->subject?->name ?? '—' }}</div></div>
                    <div class="col-md-4"><div class="text-muted">Instructor</div><div class="fw-semibold">{{ $course->instructor?->fullName() ?? 'Unassigned' }}</div></div>
                    <div class="col-md-4"><div class="text-muted">Duration</div><div class="fw-semibold">{{ $course->duration_hours ? $course->duration_hours.' hours' : '—' }}</div></div>
                </div>
                @if ($course->objectives)
                    <hr><h6 class="small fw-bold text-uppercase text-muted">Learning objectives</h6>
                    <div class="small iems-pre-line">{{ $course->objectives }}</div>
                @endif
                @if ($course->prerequisites)
                    <hr><h6 class="small fw-bold text-uppercase text-muted">Prerequisites</h6>
                    <div class="small iems-pre-line">{{ $course->prerequisites }}</div>
                @endif
                @if ($course->submitted_at || $course->approved_at)
                    <hr><h6 class="small fw-bold text-uppercase text-muted">Publication approval</h6>
                    <div class="small">
                        @if ($course->submitted_at)
                            <div>Submitted {{ $course->submitted_at->format('d M Y H:i') }}{{ $course->submitter ? ' by '.$course->submitter->name : '' }}</div>
                        @endif
                        @if ($course->approved_at)
                            <div>Approved {{ $course->approved_at->format('d M Y H:i') }}{{ $course->approver ? ' by '.$course->approver->name : '' }}</div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-person-check me-1" aria-hidden="true"></i> Enrolment</div>
            <div class="card-body d-grid gap-2">
                @if ($enrollment)
                    <div class="alert alert-success small mb-0"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>You are enrolled{{ $enrollment->enrolled_at ? ' since '.$enrollment->enrolled_at->format('d M Y') : '' }}. Status: {{ ucfirst($enrollment->status) }}.</div>
                @elseif ($student)
                    @if ($canEnrol)
                        @can('lms.view')
                            <form method="POST" action="{{ route('lms.courses.enroll', $course) }}">
                                @csrf
                                <button class="btn btn-primary w-100" @disabled($course->status !== 'published')><i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Enrol in this course</button>
                            </form>
                        @endcan
                    @else
                        <div class="alert alert-warning small mb-0">
                            <i class="bi bi-lock me-1" aria-hidden="true"></i>
                            @if ($course->usesOptionalCoursePricing())
                                This optional course requires payment of its independent course fee. An invoice is only unlocked after a verified payment; existing compulsory materials remain available.
                            @else
                                This is a paid course. A verified LMS access invoice is required before you can enrol. Free and compulsory courses are never blocked by an optional LMS fee.
                            @endif
                            @if ($feeInvoice)
                                <div class="mt-2"><a href="{{ route('finance.invoices.show', $feeInvoice) }}" class="btn btn-sm btn-outline-primary w-100">{{ $course->usesOptionalCoursePricing() ? 'Open optional course invoice' : 'Open LMS access invoice' }} ({{ number_format((float) $feeAmount, 2) }} ETB)</a></div>
                            @endif
                        </div>
                    @endif
                @else
                    <p class="small text-muted mb-0">You are viewing this course as staff. Manage enrolment from the panel below.</p>
                @endif
                @if ($canManage)
                    <hr>
                    <h6 class="small fw-bold text-uppercase text-muted">Enrol a student</h6>
                    @can('lms.enroll')
                        <form method="POST" action="{{ route('lms.courses.enroll-student', $course) }}" class="row g-2">
                            @csrf
                            <div class="col-12">
                                <select name="student_id" class="form-select form-select-sm" required aria-label="Student to enrol">
                                    <option value="">Select active student…</option>
                                    @foreach ($students as $item)
                                        <option value="{{ $item->id }}">{{ $item->fullName() }} ({{ $item->student_number }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 d-grid"><button class="btn btn-sm btn-outline-primary">Enrol student</button></div>
                        </form>
                    @endcan
                    <div class="small text-muted">Enrolled: <strong>{{ $enrollments->count() }}</strong></div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-collection-play me-1" aria-hidden="true"></i> Course content</span>
        <span class="badge-soft blue">{{ $course->lessons->count() }} lesson(s) · {{ $modules->count() }} module(s)</span>
    </div>
    <div class="card-body">
        @forelse ($modules as $module)
            <div class="border rounded p-3 mb-3">
                <div class="fw-semibold mb-2">{{ $module->position }}. {{ $module->title }}</div>
                <div class="list-group list-group-flush">
                    @forelse ($module->lessons as $lesson)
                        <div class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-semibold small">{{ $lesson->title }}</div>
                                <div class="small text-muted">{{ ucfirst($lesson->lesson_type) }}{{ $lesson->duration_minutes ? ' · '.$lesson->duration_minutes.' min' : '' }} @if (! $lesson->is_published)<span class="badge-soft amber">Draft</span>@endif</div>
                                @if ($canManage)
                                    @include('lms.courses._lesson_package', ['lesson' => $lesson])
                                @endif
                            </div>
                            @if ($canManage)
                                <form method="POST" action="{{ route('lms.lessons.destroy', $lesson) }}" data-confirm="Remove this lesson?">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-link text-danger p-0">Remove</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="small text-muted">No lessons in this module yet.</div>
                    @endforelse
                </div>
            </div>
        @empty
            @if ($lessonsWithoutModule->isEmpty())
                <div class="empty-state"><i class="bi bi-collection-play" aria-hidden="true"></i>No lessons have been added to this course yet.</div>
            @endif
        @endforelse

        @if ($lessonsWithoutModule->isNotEmpty())
            <div class="border rounded p-3 mb-3">
                <div class="fw-semibold mb-2">General lessons</div>
                <div class="list-group list-group-flush">
                    @foreach ($lessonsWithoutModule as $lesson)
                        <div class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-semibold small">{{ $lesson->title }}</div>
                                <div class="small text-muted">{{ ucfirst($lesson->lesson_type) }}{{ $lesson->duration_minutes ? ' · '.$lesson->duration_minutes.' min' : '' }}</div>
                                @if ($canManage)
                                    @include('lms.courses._lesson_package', ['lesson' => $lesson])
                                @endif
                            </div>
                            @if ($canManage)
                                <form method="POST" action="{{ route('lms.lessons.destroy', $lesson) }}" data-confirm="Remove this lesson?">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-link text-danger p-0">Remove</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="row g-4 mt-2">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header"><i class="bi bi-journal-check me-1" aria-hidden="true"></i> Assignments</div>
                    <div class="list-group list-group-flush">
                        @forelse ($course->assignments as $assignment)
                            <div class="list-group-item d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <a href="{{ route('lms.assignments.show', $assignment) }}" class="fw-semibold small text-decoration-none">{{ $assignment->title }}</a>
                                    <div class="small text-muted">Max {{ (float) $assignment->max_marks }} marks{{ $assignment->due_at ? ' · due '.$assignment->due_at->format('d M Y H:i') : '' }}</div>
                                </div>
                                @if ($canManage)
                                    <span class="badge-soft gray">{{ $assignment->submissions_count ?? $assignment->submissions()->count() }} submission(s)</span>
                                @else
                                    <a href="{{ route('lms.assignments.show', $assignment) }}" class="btn btn-sm btn-outline-primary">Open</a>
                                @endif
                            </div>
                        @empty
                            <div class="list-group-item"><div class="empty-state"><i class="bi bi-journal-check" aria-hidden="true"></i>No published assignments.</div></div>
                        @endforelse
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header"><i class="bi bi-patch-question me-1" aria-hidden="true"></i> Quizzes</div>
                    <div class="list-group list-group-flush">
                        @forelse ($course->quizzes as $quiz)
                            <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                <div>
                                    <a href="{{ route('lms.quizzes.show', $quiz) }}" class="fw-semibold small text-decoration-none">{{ $quiz->title }}</a>
                                    <div class="small text-muted">Pass {{ (float) $quiz->pass_mark_percent }}% · {{ $quiz->attempts_allowed }} attempt(s){{ $quiz->duration_minutes ? ' · '.$quiz->duration_minutes.' min' : '' }}</div>
                                </div>
                                <a href="{{ route('lms.quizzes.show', $quiz) }}" class="btn btn-sm btn-outline-primary">Open</a>
                            </div>
                        @empty
                            <div class="list-group-item"><div class="empty-state"><i class="bi bi-patch-question" aria-hidden="true"></i>No published quizzes.</div></div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@if ($canManage)
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Edit course details</span>
            @can('lms.manage')
                <form method="POST" action="{{ route('lms.courses.destroy', $course) }}" data-confirm="Delete this course and its lessons? This cannot be undone.">
                    @csrf @method('DELETE')
                    <button class="btn btn-sm btn-outline-danger" @disabled($enrollments->isNotEmpty()) title="{{ $enrollments->isNotEmpty() ? 'Courses with enrolled students cannot be deleted' : '' }}"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete course</button>
                </form>
            @endcan
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('lms.courses.update', $course) }}" class="row g-2">
                @csrf @method('PUT')
                <div class="col-md-8"><label class="form-label">Title *</label><input name="title" value="{{ old('title', $course->title) }}" class="form-control form-control-sm" required maxlength="150" aria-label="Title"></div>
                <div class="col-md-4"><label class="form-label">Course code *</label><input name="code" value="{{ old('code', $course->code) }}" class="form-control form-control-sm" required maxlength="40" aria-label="Course code"></div>
                <div class="col-md-4">
                    <label class="form-label">Category</label>
                    <select name="category_id" class="form-select form-select-sm" aria-label="Category">
                        <option value="">No category</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('category_id', $course->category_id) == $category->id)>{{ $category->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Subject</label>
                    <select name="subject_id" class="form-select form-select-sm" aria-label="Subject">
                        <option value="">No subject</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}" @selected(old('subject_id', $course->subject_id) == $subject->id)>{{ $subject->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Grade level</label>
                    <select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade level">
                        <option value="">All grades</option>
                        @foreach ($grades as $grade)
                            <option value="{{ $grade->id }}" @selected(old('grade_level_id', $course->grade_level_id) == $grade->id)>{{ $grade->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Instructor</label>
                    <select name="instructor_id" class="form-select form-select-sm" aria-label="Instructor">
                        <option value="">Assign later</option>
                        @foreach ($teachers as $teacher)
                            <option value="{{ $teacher->id }}" @selected(old('instructor_id', $course->instructor_id) == $teacher->id)>{{ $teacher->fullName() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Course type *</label>
                    <select name="course_type" class="form-select form-select-sm" required aria-label="Course type">
                        @foreach ($types as $type)
                            <option value="{{ $type }}" @selected(old('course_type', $course->course_type) === $type)>{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4"><label class="form-label">Duration (hours)</label><input type="number" min="1" max="1000" name="duration_hours" value="{{ old('duration_hours', $course->duration_hours) }}" class="form-control form-control-sm" aria-label="Duration (hours)"></div>
                <div class="col-md-6"><label class="form-label">Price (ETB)</label><input type="number" step="0.01" min="0" max="1000000" name="price" value="{{ old('price', (float) $course->price) }}" class="form-control form-control-sm" aria-label="Price (ETB)"></div>
                <div class="col-md-6 d-flex align-items-end"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_free" value="1" id="courseFree" @checked(old('is_free', $course->is_free))><label class="form-check-label small" for="courseFree">This course is free</label></div></div>
                <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="optional_pricing_enabled" value="1" id="courseOptionalPricing" @checked(old('optional_pricing_enabled', $course->optional_pricing_enabled))><label class="form-check-label small" for="courseOptionalPricing">Bill this optional course independently at its course price</label></div></div>
                <div class="col-md-6"><div class="form-text">Independent optional-course pricing applies to paid supplementary or public courses; otherwise the school LMS access fee applies.</div></div>
                <div class="col-12"><label class="form-label">Description</label><textarea name="description" rows="2" class="form-control form-control-sm" maxlength="5000" aria-label="Description">{{ old('description', $course->description) }}</textarea></div>
                <div class="col-md-6"><label class="form-label">Learning objectives</label><textarea name="objectives" rows="2" class="form-control form-control-sm" maxlength="3000" aria-label="Learning objectives">{{ old('objectives', $course->objectives) }}</textarea></div>
                <div class="col-md-6"><label class="form-label">Prerequisites</label><textarea name="prerequisites" rows="2" class="form-control form-control-sm" maxlength="2000" aria-label="Prerequisites">{{ old('prerequisites', $course->prerequisites) }}</textarea></div>
                <div class="col-12 d-flex justify-content-end"><button class="btn btn-sm btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save changes</button></div>
            </form>
            @if ($enrollments->isNotEmpty())
                <div class="small text-muted mt-2">This course has enrolled students and cannot be deleted; unpublish it instead.</div>
            @endif
        </div>
    </div>
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Add module</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('lms.modules.store', $course) }}" class="row g-2">
                        @csrf
                        <div class="col-md-8"><input name="title" class="form-control form-control-sm" required maxlength="150" placeholder="Module title" aria-label="Module title"></div>
                        <div class="col-md-4 d-grid"><button class="btn btn-sm btn-primary">Add module</button></div>
                    </form>
                </div>
            </div>

            <div class="card mt-4">
                <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Add lesson</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('lms.lessons.store', $course) }}" enctype="multipart/form-data" class="row g-2">
                        @csrf
                        <div class="col-md-8"><label class="form-label">Title *</label><input name="title" class="form-control form-control-sm" required maxlength="150" aria-label="Title"></div>
                        <div class="col-md-4">
                            <label class="form-label">Module</label>
                            <select name="course_module_id" class="form-select form-select-sm" aria-label="Module">
                                <option value="">No module</option>
                                @foreach ($modules as $module)
                                    <option value="{{ $module->id }}">{{ $module->title }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Type *</label>
                            <select name="lesson_type" class="form-select form-select-sm" required aria-label="Type">
                                @foreach (['text' => 'Text', 'video' => 'Video link', 'document' => 'Document', 'link' => 'External link'] as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label">Duration (min)</label><input type="number" min="1" name="duration_minutes" class="form-control form-control-sm" aria-label="Duration (min)"></div>
                        <div class="col-md-4"><label class="form-label">Video URL</label><input type="url" name="video_url" class="form-control form-control-sm" placeholder="https://…" aria-label="Video URL"></div>
                        <div class="col-12"><label class="form-label">Content</label><textarea name="content" rows="3" class="form-control form-control-sm" maxlength="20000" aria-label="Content"></textarea></div>
                        <div class="col-md-8"><label class="form-label">Attachment file</label><input type="file" name="file" class="form-control form-control-sm" accept=".pdf,.doc,.docx,.ppt,.pptx,.mp4,.jpg,.jpeg,.png" aria-label="Attachment file"></div>
                        <div class="col-md-4 d-flex align-items-end">
                            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_published" value="1" id="lessonPublished" checked><label class="form-check-label small" for="lessonPublished">Published</label></div>
                        </div>
                        <div class="col-12 d-grid"><button class="btn btn-sm btn-primary">Add lesson</button></div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card mb-4">
                <div class="card-header"><i class="bi bi-journal-plus me-1" aria-hidden="true"></i> Add assignment</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('lms.assignments.store', $course) }}" enctype="multipart/form-data" class="row g-2">
                        @csrf
                        <div class="col-md-8"><label class="form-label">Title *</label><input name="title" class="form-control form-control-sm" required maxlength="150" aria-label="Title"></div>
                        <div class="col-md-4"><label class="form-label">Max marks *</label><input type="number" step="0.5" min="1" name="max_marks" value="10" class="form-control form-control-sm" required aria-label="Max marks"></div>
                        <div class="col-md-6"><label class="form-label">Due at</label><input type="datetime-local" name="due_at" class="form-control form-control-sm" aria-label="Due at"></div>
                        <div class="col-md-6"><label class="form-label">Attachment</label><input type="file" name="attachment" class="form-control form-control-sm" aria-label="Attachment"></div>
                        <div class="col-12"><label class="form-label">Description</label><textarea name="description" rows="2" class="form-control form-control-sm" maxlength="5000" aria-label="Description"></textarea></div>
                        <div class="col-md-6 d-flex align-items-end"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_published" value="1" checked id="assignmentPublished"><label class="form-check-label small" for="assignmentPublished">Published</label></div></div>
                        <div class="col-md-6 d-grid"><button class="btn btn-sm btn-primary">Add assignment</button></div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="bi bi-patch-question me-1" aria-hidden="true"></i> Add quiz</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('lms.quizzes.store', $course) }}" class="row g-2">
                        @csrf
                        <div class="col-md-8"><label class="form-label">Title *</label><input name="title" class="form-control form-control-sm" required maxlength="150" aria-label="Title"></div>
                        <div class="col-md-4"><label class="form-label">Pass mark % *</label><input type="number" step="0.01" min="0" max="100" name="pass_mark_percent" value="50" class="form-control form-control-sm" required aria-label="Pass mark %"></div>
                        <div class="col-md-4"><label class="form-label">Attempts *</label><input type="number" min="1" max="10" name="attempts_allowed" value="1" class="form-control form-control-sm" required aria-label="Attempts"></div>
                        <div class="col-md-4"><label class="form-label">Duration (min)</label><input type="number" min="1" name="duration_minutes" class="form-control form-control-sm" aria-label="Duration (min)"></div>
                        <div class="col-md-4 d-flex align-items-end"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_published" value="1" id="quizPublished"><label class="form-check-label small" for="quizPublished">Published</label></div></div>
                        <div class="col-md-6"><label class="form-label">Available from</label><input type="datetime-local" name="available_from" class="form-control form-control-sm" aria-label="Available from"></div>
                        <div class="col-md-6"><label class="form-label">Available until</label><input type="datetime-local" name="available_until" class="form-control form-control-sm" aria-label="Available until"></div>
                        <div class="col-12"><label class="form-label">Description</label><textarea name="description" rows="2" class="form-control form-control-sm" maxlength="3000" aria-label="Description"></textarea></div>
                        <div class="col-12 d-grid"><button class="btn btn-sm btn-primary">Create quiz and add questions</button></div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
