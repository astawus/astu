@extends('layouts.app')

@section('title', $assignment->title)
@section('header', $assignment->title)
@section('subtitle', ($assignment->course?->title ?? 'Course').' · '.($assignment->due_at ? 'Due '.$assignment->due_at->format('d M Y H:i') : 'No due date').' · Max '.(float) $assignment->max_marks.' marks')

@section('actions')
    @if ($assignment->course)
        <a href="{{ route('lms.courses.show', $assignment->course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Course</a>
        @if ($enrolled)
            <a href="{{ route('lms.courses.learn', $assignment->course) }}" class="btn btn-sm btn-success"><i class="bi bi-play-circle me-1" aria-hidden="true"></i>Learning space</a>
        @endif
    @endif
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-journal-text me-1" aria-hidden="true"></i> Assignment brief</div>
            <div class="card-body">
                <p class="iems-pre-line">{{ $assignment->description ?: 'No additional instructions were provided.' }}</p>
                @if ($assignment->attachment_path)
                    <div class="alert alert-light border small mb-0"><i class="bi bi-paperclip me-1" aria-hidden="true"></i>An attachment is stored for this assignment. If you cannot open it, ask your instructor to share the file through the e-library.</div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-person-check me-1" aria-hidden="true"></i> Your submission</div>
            <div class="card-body">
                @if ($submission)
                    <div class="d-flex justify-content-between small mb-2"><span class="text-muted">Status</span><span class="badge-soft {{ $submission->status === 'graded' ? 'green' : ($submission->status === 'late' ? 'amber' : 'blue') }}">{{ ucfirst($submission->status) }}</span></div>
                    <div class="d-flex justify-content-between small mb-2"><span class="text-muted">Submitted</span><span>{{ $submission->submitted_at?->format('d M Y H:i') ?? '—' }}</span></div>
                    <div class="d-flex justify-content-between small mb-2"><span class="text-muted">Marks</span><span class="fw-semibold">{{ $submission->marks_obtained !== null ? (float) $submission->marks_obtained.' / '.(float) $assignment->max_marks : 'Not graded' }}</span></div>
                    @if ($submission->feedback)
                        <hr><div class="small"><span class="text-muted">Feedback:</span> {{ $submission->feedback }}</div>
                    @endif
                    @if ($submission->content)
                        <hr><div class="small iems-pre-line">{{ \Illuminate\Support\Str::limit($submission->content, 400) }}</div>
                    @endif
                    @if ($submission->original_name)
                        <div class="small text-muted mt-2"><i class="bi bi-paperclip me-1" aria-hidden="true"></i>{{ $submission->original_name }}</div>
                    @endif
                @elseif ($student && $enrolled)
                    <p class="small text-muted">You have not submitted this assignment yet.</p>
                @elseif ($student)
                    <p class="small text-muted mb-0">You must be enrolled in the course to submit.</p>
                @endif

                @if ($student && $enrolled && $submission?->status !== 'graded' && $assignment->is_published)
                    <hr>
                    <form method="POST" action="{{ route('lms.assignments.submit', $assignment) }}" enctype="multipart/form-data" class="row g-2">
                        @csrf
                        <div class="col-12"><label class="form-label">Answer</label><textarea name="content" rows="4" class="form-control form-control-sm" maxlength="20000" aria-label="Answer">{{ old('content', $submission?->content) }}</textarea></div>
                        <div class="col-12"><label class="form-label">Attach a file</label><input type="file" name="file" class="form-control form-control-sm" accept=".pdf,.doc,.docx,.ppt,.pptx,.zip,.jpg,.jpeg,.png" aria-label="Attach a file"></div>
                        <div class="col-12 d-grid"><button class="btn btn-sm btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>{{ $submission ? 'Replace submission' : 'Submit assignment' }}</button></div>
                    </form>
                @elseif ($assignment->due_at && now()->greaterThan($assignment->due_at) && ! $submission)
                    <div class="alert alert-warning small mb-0">The due date has passed. A submission now would be flagged as late.</div>
                @endif
            </div>
        </div>
    </div>
</div>

@if ($canManage)
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-people me-1" aria-hidden="true"></i> Submissions</span>
            <span class="badge-soft blue">{{ $assignment->submissions->count() }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th scope="col">Student</th><th scope="col">Submitted</th><th scope="col">Status</th><th scope="col" class="text-end">Marks</th><th scope="col">Feedback / grading</th></tr></thead>
                <tbody>
                    @forelse ($assignment->submissions as $item)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $item->student?->fullName() ?? '—' }}</div>
                                <small class="text-muted">{{ $item->student?->student_number }}</small>
                            </td>
                            <td class="small">{{ $item->submitted_at?->format('d M Y H:i') ?? '—' }}@if ($item->original_name)<div class="text-muted"><i class="bi bi-paperclip" aria-hidden="true"></i> {{ $item->original_name }}</div>@endif</td>
                            <td><span class="badge-soft {{ $item->status === 'graded' ? 'green' : ($item->status === 'late' ? 'amber' : 'blue') }}">{{ ucfirst($item->status) }}</span></td>
                            <td class="text-end fw-semibold">{{ $item->marks_obtained !== null ? (float) $item->marks_obtained : '—' }}</td>
                            <td class="iems-minw-280">
                                @if ($item->content)
                                    <div class="small text-muted mb-2 iems-pre-line">{{ \Illuminate\Support\Str::limit($item->content, 220) }}</div>
                                @endif
                                <form method="POST" action="{{ route('lms.submissions.grade', $item) }}" class="row g-1">
                                    @csrf
                                    <div class="col-4"><input type="number" step="0.01" min="0" max="{{ (float) $assignment->max_marks }}" name="marks_obtained" value="{{ $item->marks_obtained !== null ? (float) $item->marks_obtained : '' }}" class="form-control form-control-sm" placeholder="Marks" required aria-label="Marks obtained by {{ $item->student?->fullName() ?? 'student' }}"></div>
                                    <div class="col-5"><input name="feedback" value="{{ $item->feedback }}" class="form-control form-control-sm" placeholder="Feedback" maxlength="3000" aria-label="Feedback for {{ $item->student?->fullName() ?? 'student' }}"></div>
                                    <div class="col-3 d-grid"><button class="btn btn-sm btn-outline-primary">Grade</button></div>
                                </form>
                                @if ($item->grader)
                                    <div class="small text-muted mt-1">Graded by {{ $item->grader->name }} on {{ $item->graded_at?->format('d M Y') }}</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty-state"><i class="bi bi-inbox" aria-hidden="true"></i>No submissions yet.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
