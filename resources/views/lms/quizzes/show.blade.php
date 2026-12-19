@extends('layouts.app')

@section('title', $quiz->title)
@section('header', $quiz->title)
@section('subtitle', ($quiz->course?->title ?? 'Course').' · '.(float) $totalMarks.' total marks · pass '.(float) $quiz->pass_mark_percent.'% · '.$quiz->attempts_allowed.' attempt(s) allowed')

@section('actions')
    @if ($quiz->course)
        <a href="{{ route('lms.courses.show', $quiz->course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Course</a>
    @endif
    @if ($student && $enrollment && ! $activeAttempt && $quiz->is_published)
        <form method="POST" action="{{ route('lms.quizzes.attempt', $quiz) }}">
            @csrf
            <button class="btn btn-sm btn-primary"><i class="bi bi-play-circle me-1" aria-hidden="true"></i>Start attempt</button>
        </form>
    @endif
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

@if ($quiz->description)
    <div class="alert alert-light border small">{{ $quiz->description }}</div>
@endif

<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-info-circle me-1" aria-hidden="true"></i> Quiz rules</div>
            <div class="card-body small">
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Questions</span><span class="fw-semibold">{{ $quiz->questions->count() }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Total marks</span><span class="fw-semibold">{{ (float) $totalMarks }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Pass mark</span><span class="fw-semibold">{{ (float) $quiz->pass_mark_percent }}%</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Attempts allowed</span><span class="fw-semibold">{{ $quiz->attempts_allowed }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Duration</span><span class="fw-semibold">{{ $quiz->duration_minutes ? $quiz->duration_minutes.' min' : 'Untimed' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Available from</span><span>{{ $quiz->available_from?->format('d M Y H:i') ?? 'Anytime' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Available until</span><span>{{ $quiz->available_until?->format('d M Y H:i') ?? 'No end' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Published</span><span class="badge-soft {{ $quiz->is_published ? 'green' : 'gray' }}">{{ $quiz->is_published ? 'Yes' : 'No' }}</span></div>
                <hr>
                <div class="text-muted">Objective answers are graded automatically. Written short answers are compared to the expected answer; unmatched responses are flagged for instructor review.</div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-clock-history me-1" aria-hidden="true"></i> Your attempts</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">#</th><th scope="col">Started</th><th scope="col">Submitted</th><th scope="col" class="text-end">Score</th><th scope="col">Status</th><th scope="col" class="text-end"></th></tr></thead>
                    <tbody>
                        @forelse ($attempts as $attempt)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td class="small">{{ $attempt->started_at?->format('d M Y H:i') }}</td>
                                <td class="small">{{ $attempt->submitted_at?->format('d M Y H:i') ?? '—' }}</td>
                                <td class="text-end fw-semibold">{{ $attempt->max_score > 0 ? number_format((float) $attempt->score, 2).' / '.number_format((float) $attempt->max_score, 2) : '—' }}</td>
                                <td><span class="badge-soft {{ $attempt->status === 'graded' ? 'green' : ($attempt->status === 'submitted' ? 'amber' : 'blue') }}">{{ ucfirst(str_replace('_', ' ', $attempt->status)) }}</span></td>
                                <td class="text-end">
                                    @if ($attempt->status === 'in_progress')
                                        <a href="{{ route('lms.quizzes.show', ['quiz' => $quiz, 'attempt' => $attempt->id]) }}" class="btn btn-sm btn-primary">Continue</a>
                                    @else
                                        <a href="{{ route('lms.quizzes.show', ['quiz' => $quiz, 'attempt' => $attempt->id]) }}" class="btn btn-sm btn-outline-secondary">Review</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted small">No attempts yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($student && $enrollment && ! $activeAttempt && $quiz->is_published)
                <div class="card-body border-top">
                    <form method="POST" action="{{ route('lms.quizzes.attempt', $quiz) }}">
                        @csrf
                        <button class="btn btn-primary btn-sm"><i class="bi bi-play-circle me-1" aria-hidden="true"></i>Start a new attempt</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>

@if ($activeAttempt)
    <form method="POST" action="{{ route('lms.attempts.submit', $activeAttempt) }}">
        @csrf
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Attempt in progress</span>
                <span class="small text-muted">Started {{ $activeAttempt->started_at?->format('d M Y H:i') }}</span>
            </div>
            <div class="card-body d-grid gap-4">
                @foreach ($quiz->questions as $question)
                    <div class="border rounded p-3">
                        <div class="d-flex justify-content-between gap-2 mb-2">
                            <div class="fw-semibold">Q{{ $loop->iteration }}. {{ $question->question_text }}</div>
                            <span class="badge-soft gray text-nowrap">{{ (float) $question->marks }} mk</span>
                        </div>
                        @if ($question->question_type === 'mcq')
                            <div class="d-grid gap-2">
                                @foreach (($question->options ?? []) as $index => $option)
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="answers[{{ $question->id }}]" id="q{{ $question->id }}-{{ $index }}" value="{{ $index }}">
                                        <label class="form-check-label small" for="q{{ $question->id }}-{{ $index }}">{{ chr(65 + $index) }}. {{ $option }}</label>
                                    </div>
                                @endforeach
                            </div>
                        @elseif ($question->question_type === 'true_false')
                            <div class="d-flex gap-3">
                                <div class="form-check"><input class="form-check-input" type="radio" name="answers[{{ $question->id }}]" id="q{{ $question->id }}-true" value="true"><label class="form-check-label small" for="q{{ $question->id }}-true">True</label></div>
                                <div class="form-check"><input class="form-check-input" type="radio" name="answers[{{ $question->id }}]" id="q{{ $question->id }}-false" value="false"><label class="form-check-label small" for="q{{ $question->id }}-false">False</label></div>
                            </div>
                        @else
                            <input name="answers[{{ $question->id }}]" class="form-control form-control-sm" maxlength="500" placeholder="Your answer" aria-label="Answer to question {{ $loop->iteration }}">
                        @endif
                    </div>
                @endforeach
            </div>
            <div class="card-footer d-flex justify-content-end">
                <button class="btn btn-sm btn-primary" data-confirm="Submit this attempt? You cannot change answers after submission."><i class="bi bi-send me-1" aria-hidden="true"></i>Submit attempt</button>
            </div>
        </div>
    </form>
@endif

@if ($student && $attempts->isNotEmpty() && ! $activeAttempt)
    @php($review = $attempts->firstWhere('id', request('attempt')))
    @if ($review && $review->status !== 'in_progress')
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-search me-1" aria-hidden="true"></i> Attempt review</div>
            <div class="card-body small">
                <p class="text-muted">Automatic marks for this attempt: <strong>{{ number_format((float) $review->score, 2) }}</strong> of {{ number_format((float) $review->max_score, 2) }}. Detailed per-question marks are visible to instructors; contact your teacher for feedback on written answers.</p>
            </div>
        </div>
    @endif
@endif

@if ($canManage)
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><i class="bi bi-list-ol me-1" aria-hidden="true"></i> Questions ({{ $quiz->questions->count() }})</div>
                <div class="list-group list-group-flush">
                    @forelse ($quiz->questions as $index => $question)
                        <div class="list-group-item">
                            <div class="fw-semibold small">Q{{ $index + 1 }}. {{ $question->question_text }}</div>
                            <div class="small text-muted">{{ ucfirst(str_replace('_', ' ', $question->question_type)) }} · {{ (float) $question->marks }} mark(s)</div>
                            @if ($question->options)
                                <ul class="small mb-0 mt-1 ps-3">
                                    @foreach ($question->options as $optionIndex => $option)
                                        <li class="{{ in_array($optionIndex, $question->correct_answer ?? [], false) ? 'text-success fw-semibold' : '' }}">{{ chr(65 + $optionIndex) }}. {{ $option }}</li>
                                    @endforeach
                                </ul>
                            @elseif ($question->correct_answer)
                                <div class="small text-success">Expected: {{ implode(', ', $question->correct_answer) }}</div>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item"><div class="empty-state"><i class="bi bi-list-ol" aria-hidden="true"></i>No questions yet. Add the first question below.</div></div>
                    @endforelse
                </div>
                <div class="card-body border-top">
                    <h6 class="small fw-bold text-uppercase text-muted">Add question</h6>
                    <form method="POST" action="{{ route('lms.quizzes.questions', $quiz) }}" class="row g-2">
                        @csrf
                        <div class="col-md-5">
                            <label class="form-label">Type *</label>
                            <select name="question_type" class="form-select form-select-sm" required aria-label="Type">
                                @foreach ($questionTypes as $type)
                                    <option value="{{ $type }}">{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label">Marks *</label><input type="number" step="0.5" min="0.5" max="100" name="marks" value="1" class="form-control form-control-sm" required aria-label="Marks"></div>
                        <div class="col-12"><label class="form-label">Question *</label><textarea name="question_text" rows="2" class="form-control form-control-sm" required maxlength="2000" aria-label="Question"></textarea></div>
                        <div class="col-12"><label class="form-label">Options (MCQ only, one per line)</label><textarea name="options_text" rows="3" class="form-control form-control-sm" maxlength="2000" placeholder="Option A&#10;Option B&#10;Option C" aria-label="Options (MCQ only, one per line)"></textarea></div>
                        <div class="col-md-4"><label class="form-label">Correct option index (0 = first)</label><input type="number" min="0" max="9" name="correct_index" class="form-control form-control-sm" aria-label="Correct option index (0 = first)"></div>
                        <div class="col-md-4"><label class="form-label">Correct text (true/false or short answer)</label><input name="correct_text" class="form-control form-control-sm" maxlength="500" aria-label="Correct text (true/false or short answer)"></div>
                        <div class="col-md-4 d-grid align-self-end"><button class="btn btn-sm btn-primary">Add question</button></div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-people me-1" aria-hidden="true"></i> Student attempts</span>
                    <span class="badge-soft blue">{{ $allAttempts->count() }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead><tr><th scope="col">Student</th><th scope="col">Started</th><th scope="col" class="text-end">Score</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                            @forelse ($allAttempts as $attempt)
                                <tr>
                                    <td class="small">{{ $students[$attempt->student_id]?->fullName() ?? '—' }}</td>
                                    <td class="small">{{ $attempt->started_at?->format('d M H:i') }}</td>
                                    <td class="text-end">{{ $attempt->max_score > 0 ? number_format((float) $attempt->score, 2).' / '.number_format((float) $attempt->max_score, 2) : '—' }}</td>
                                    <td><span class="badge-soft {{ $attempt->status === 'graded' ? 'green' : ($attempt->status === 'submitted' ? 'amber' : 'blue') }}">{{ ucfirst(str_replace('_', ' ', $attempt->status)) }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted small">No attempts recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
