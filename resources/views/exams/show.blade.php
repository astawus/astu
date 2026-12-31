@extends('layouts.app')

@section('title', $exam->title)
@section('header', $exam->title)
@section('subtitle', $exam->subject?->name.' · '.$exam->gradeLevel?->name.' '.$exam->section?->name.' · '.ucfirst(str_replace('_', ' ', $exam->type)).' · Max '.(float) $exam->max_marks.' / Pass '.(float) $exam->pass_marks)

@section('actions')
    <a href="{{ route('exams.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Examinations</a>
    <a href="{{ route('exams.invigilation.index', $exam) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person-check me-1" aria-hidden="true"></i>Invigilation roster</a>
    @can('exams.item_analysis')
        <a href="{{ route('exams.analysis', $exam) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i>Item analysis</a>
    @endcan
    @can('exams.marks')
        @if ($exam->questions->isNotEmpty())
            <a href="{{ route('exams.responses', $exam) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-ui-checks me-1" aria-hidden="true"></i>Record responses</a>
        @endif
    @endcan
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@if (session('aiken_errors'))
    <div class="alert alert-warning">
        <div class="fw-semibold small mb-1">Aiken import validation errors</div>
        <ul class="mb-0 small">
            @foreach (session('aiken_errors') as $aikenError)
                <li>
                    @if (! empty($aikenError['question'])) Question {{ $aikenError['question'] }}@endif
                    @if (! empty($aikenError['line'])) (line {{ $aikenError['line'] }})@endif
                    {{ $aikenError['message'] }}
                </li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><i class="bi bi-info-circle me-1" aria-hidden="true"></i> Examination overview</span>
                @include('exams._status', ['exam' => $exam])
            </div>
            <div class="card-body">
                <div class="row g-3 small mb-3">
                    <div class="col-md-3"><div class="text-muted">Exam date</div><div class="fw-semibold">{{ $exam->exam_date?->format('d M Y') ?? 'TBA' }}</div></div>
                    <div class="col-md-3"><div class="text-muted">Academic period</div><div class="fw-semibold">{{ $exam->academicTerm?->name ?? '—' }} · {{ $exam->academicYear?->name }}</div></div>
                    <div class="col-md-3"><div class="text-muted">Weight</div><div class="fw-semibold">{{ (float) $exam->weight }}%</div></div>
                    <div class="col-md-3"><div class="text-muted">Duration</div><div class="fw-semibold">{{ $exam->duration_minutes ? $exam->duration_minutes.' min' : '—' }}</div></div>
                </div>
                @if ($exam->instructions)
                    <div class="alert alert-light border small mb-0"><strong>Instructions:</strong> {{ $exam->instructions }}</div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-diagram-2 me-1" aria-hidden="true"></i> Result workflow</div>
            <div class="card-body d-grid gap-2">
                @if ($exam->status === 'draft')
                    @if ($canEditMarks)
                        <p class="small text-muted mb-1">Enter marks for all active students, then submit for approval.</p>
                    @endif
                    @can('exams.marks')
                        <form method="POST" action="{{ route('exams.submit', $exam) }}">@csrf<button class="btn btn-sm btn-warning w-100" @disabled(! $canEditMarks)><i class="bi bi-send me-1" aria-hidden="true"></i>Submit for approval</button></form>
                    @endcan
                @elseif ($exam->status === 'submitted')
                    <p class="small text-muted mb-1">Submitted by {{ $exam->submitted_at?->format('d M Y H:i') }}. Awaiting reviewer approval.</p>
                    @can('exams.approve')
                        <form method="POST" action="{{ route('exams.approve', $exam) }}" class="d-grid gap-2">
                            @csrf
                            <input name="remarks" class="form-control form-control-sm" placeholder="Approval remarks (optional)" maxlength="500" aria-label="Approval remarks">
                            <button class="btn btn-sm btn-primary w-100"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Approve results</button>
                        </form>
                    @endcan
                @elseif ($exam->status === 'approved')
                    <p class="small text-muted mb-1">Approved by {{ $exam->approved_at?->format('d M Y H:i') }}. Publish to release to students and parents.</p>
                    @can('exams.publish')
                        <form method="POST" action="{{ route('exams.publish', $exam) }}" data-confirm="Publish these results to students and parents?">@csrf<button class="btn btn-sm btn-success w-100"><i class="bi bi-broadcast me-1" aria-hidden="true"></i>Publish results</button></form>
                    @endcan
                @elseif ($exam->published_at !== null && $exam->locked_at === null)
                    <p class="small text-muted mb-1">Published on {{ $exam->published_at->format('d M Y H:i') }}. Lock to make results permanently read-only.</p>
                    @can('exams.lock')
                        <form method="POST" action="{{ route('exams.lock', $exam) }}" data-confirm="Lock results permanently?">@csrf<button class="btn btn-sm btn-dark w-100"><i class="bi bi-lock me-1" aria-hidden="true"></i>Lock results</button></form>
                    @endcan
                @else
                    <p class="small text-muted mb-1">This examination is locked. Results are read-only except through authorised, audited corrections.</p>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i> Exam paper</span>
        @if ($exam->paper_path)
            <span class="badge-soft green">Uploaded</span>
        @else
            <span class="badge-soft gray">Not uploaded</span>
        @endif
    </div>
    <div class="card-body">
        @if ($exam->paper_path)
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <div class="fw-semibold small">{{ $exam->paper_original_name ?: 'Exam paper' }}</div>
                    <div class="small text-muted">
                        {{ $exam->paper_mime_type ?: 'Document' }}
                        @if ($exam->paper_size_bytes) · {{ number_format($exam->paper_size_bytes / 1024, 1) }} KB @endif
                        @if ($exam->paper_uploaded_at) · uploaded {{ $exam->paper_uploaded_at->format('d M Y H:i') }} @endif
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @can('exams.view')
                        <a href="{{ route('exams.paper.download', $exam) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-download me-1" aria-hidden="true"></i>Download paper</a>
                    @endcan
                    @can('exams.create')
                        <form method="POST" action="{{ route('exams.paper.destroy', $exam) }}" data-confirm="Remove this exam paper?">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Remove paper</button>
                        </form>
                    @endcan
                </div>
            </div>
        @else
            <p class="small text-muted">Upload the official question paper as PDF, DOC or DOCX. Files are stored privately and can only be downloaded by authorised staff.</p>
        @endif
        @can('exams.create')
            <form method="POST" action="{{ route('exams.paper.store', $exam) }}" enctype="multipart/form-data" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-8">
                    <label class="form-label" for="examPaperFile">{{ $exam->paper_path ? 'Replace exam paper' : 'Upload exam paper' }} (PDF, DOC, DOCX; max 20 MB)</label>
                    <input type="file" name="paper" id="examPaperFile" class="form-control form-control-sm" accept=".pdf,.doc,.docx" required aria-label="Exam paper file">
                </div>
                <div class="col-md-4">
                    <button class="btn btn-sm btn-primary w-100"><i class="bi bi-upload me-1" aria-hidden="true"></i>{{ $exam->paper_path ? 'Replace paper' : 'Upload paper' }}</button>
                </div>
            </form>
        @endcan
    </div>
</div>

@php($bulkEnabled = $canEditMarks && auth()->user()->hasPermission('exams.marks'))

<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Marks entry</span>
        <div class="d-flex align-items-center gap-2">
            <span class="small text-muted">{{ $roster->count() }} active student(s) · {{ $marks->count() }} mark record(s)</span>
            @if ($canEditMarks)
                @can('exams.marks')
                    <a href="{{ route('exams.marks.import.form', $exam) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-filetype-csv me-1" aria-hidden="true"></i>Import CSV</a>
                @endcan
            @endif
        </div>
    </div>
    <form method="POST" action="{{ route('exams.marks.store', $exam) }}" data-bulk-form data-bulk-kind="marks">
        @csrf
        @if ($bulkEnabled && $roster->isNotEmpty())
            <div class="card-body iems-bulk-toolbar d-flex flex-wrap align-items-end gap-2">
                <div class="me-auto">
                    <span class="fw-semibold small" data-bulk-count aria-live="polite">0 selected</span>
                    <div class="small text-muted">Apply a value to the checked students, then save marks.</div>
                </div>
                <div>
                    <label class="form-label small mb-1" for="bulkMarksValue">Score for selected</label>
                    <div class="input-group input-group-sm">
                        <input type="number" id="bulkMarksValue" class="form-control" step="any" inputmode="decimal" data-bulk-marks-input aria-label="Score for selected students">
                        <button type="button" class="btn btn-outline-primary" data-bulk-action="set-marks" data-bulk-max="{{ (float) $exam->max_marks }}" disabled>Set score</button>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-danger" data-bulk-action="mark-absent" disabled>
                    <i class="bi bi-person-x me-1" aria-hidden="true"></i>Mark absent
                </button>
                <div class="small text-muted w-100" data-bulk-status role="status" aria-live="polite"></div>
            </div>
        @endif
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        @if ($bulkEnabled)
                            <th scope="col"><span class="visually-hidden">Select</span><input type="checkbox" class="form-check-input" data-bulk-select-all aria-label="Select all students"></th>
                        @endif
                        <th scope="col">#</th><th scope="col">Student</th><th scope="col" class="iems-w-180">Marks (max {{ (float) $exam->max_marks }})</th><th scope="col" class="iems-w-120">Absent</th><th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($roster as $index => $student)
                        @php($mark = $marks[$student->id] ?? null)
                        <tr>
                            @if ($bulkEnabled)
                                <td><input type="checkbox" class="form-check-input" data-bulk-select value="{{ $student->id }}" aria-label="Select {{ $student->fullName() }}"></td>
                            @endif
                            <td class="text-muted">{{ $index + 1 }}</td>
                            <td>
                                <div class="fw-semibold">{{ $student->fullName() }}</div>
                                <small class="text-muted">{{ $student->student_number }}</small>
                            </td>
                            <td>
                                <input type="number" step="0.01" min="0" max="{{ (float) $exam->max_marks }}"
                                       name="marks[{{ $student->id }}][marks]"
                                       value="{{ old('marks.'.$student->id.'.marks', $mark && ! $mark->is_absent ? (float) $mark->marks_obtained : '') }}"
                                       class="form-control form-control-sm" aria-label="Marks for {{ $student->fullName() }}" data-bulk-marks-field @disabled(! $canEditMarks)>
                            </td>
                            <td>
                                <div class="form-check">
                                    <input type="checkbox" class="form-check-input" id="absent-{{ $student->id }}" name="marks[{{ $student->id }}][absent]" value="1" data-bulk-absent-field @checked(old('marks.'.$student->id.'.absent', $mark?->is_absent)) @disabled(! $canEditMarks)>
                                    <label class="form-check-label small" for="absent-{{ $student->id }}">Absent</label>
                                </div>
                            </td>
                            <td>
                                @if ($mark)
                                    <span class="badge-soft {{ $mark->is_absent ? 'red' : 'green' }}">{{ $mark->is_absent ? 'Absent' : 'Recorded' }}</span>
                                    <div class="small text-muted">Updated {{ $mark->updated_at?->format('d M H:i') }}</div>
                                @else
                                    <span class="badge-soft gray">Not entered</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $bulkEnabled ? 6 : 5 }}"><x-empty-state icon="people">No active students in this section.</x-empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($canEditMarks && $roster->isNotEmpty())
            @can('exams.marks')
                <div class="card-footer d-flex justify-content-between align-items-center">
                    <small class="text-muted">Leaving marks blank marks the student absent. Marks cannot exceed {{ (float) $exam->max_marks }}.</small>
                    <button class="btn btn-sm btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save marks</button>
                </div>
            @endcan
        @endif
    </form>
</div>

@if ($exam->published_at !== null || $corrections->isNotEmpty())
    <div class="card mb-4" id="result-corrections">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><i class="bi bi-shield-check me-1" aria-hidden="true"></i> Result corrections</span>
            <span class="badge-soft {{ $corrections->isEmpty() ? 'gray' : 'amber' }}">{{ $corrections->count() }} recorded</span>
        </div>
        <div class="card-body">
            <p class="small text-muted">Published and locked results cannot be changed through normal marks entry. Authorised corrections require a reason and are permanently recorded below and in the audit trail.</p>

            @can('exams.correct')
                @if ($markedStudents->isNotEmpty())
                    <form method="POST" action="{{ route('exams.marks.correct', $exam) }}" class="row g-2 align-items-end mb-4">
                        @csrf
                        <div class="col-md-4">
                            <label class="form-label" for="correctionStudent">Student</label>
                            <select name="student_id" id="correctionStudent" class="form-select form-select-sm" required>
                                @foreach ($markedStudents as $student)
                                    <option value="{{ $student->id }}" @selected((int) old('student_id') === $student->id)>{{ $student->fullName() }} ({{ $student->student_number }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="correctionMarks">Corrected marks</label>
                            <input type="number" step="0.01" min="0" max="{{ (float) $exam->max_marks }}" name="marks" id="correctionMarks" value="{{ old('marks') }}" class="form-control form-control-sm" aria-label="Corrected marks">
                        </div>
                        <div class="col-md-2">
                            <div class="form-check mb-1">
                                <input type="checkbox" class="form-check-input" id="correctionAbsent" name="absent" value="1" @checked(old('absent'))>
                                <label class="form-check-label small" for="correctionAbsent">Mark absent</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="correctionReason">Reason *</label>
                            <input type="text" name="reason" id="correctionReason" value="{{ old('reason') }}" class="form-control form-control-sm" required minlength="5" maxlength="1000" aria-label="Correction reason">
                        </div>
                        <div class="col-12 d-flex flex-wrap align-items-center gap-2">
                            <button class="btn btn-sm btn-warning"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Apply audited correction</button>
                            <span class="small text-muted">Leave marks blank and tick absent to record an absence. Marks cannot exceed {{ (float) $exam->max_marks }}.</span>
                        </div>
                    </form>
                @endif
            @endcan

            @if ($corrections->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Student</th>
                                <th scope="col">Previous</th>
                                <th scope="col">Corrected to</th>
                                <th scope="col">Reason</th>
                                <th scope="col">Recorded</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($corrections as $correction)
                                <tr>
                                    <td>
                                        <div class="fw-semibold small">{{ $correction->student?->fullName() ?? 'Student removed' }}</div>
                                        <small class="text-muted">{{ $correction->student?->student_number }}</small>
                                    </td>
                                    <td class="small">{{ $correction->old_is_absent ? 'Absent' : number_format((float) $correction->old_marks_obtained, 2).' / '.(float) $exam->max_marks }}</td>
                                    <td class="small">{{ $correction->new_is_absent ? 'Absent' : number_format((float) $correction->new_marks_obtained, 2).' / '.(float) $exam->max_marks }}</td>
                                    <td class="small">{{ $correction->reason }}</td>
                                    <td>
                                        <div class="small">{{ $correction->correctedBy?->name ?? 'System' }}</div>
                                        <small class="text-muted">{{ $correction->created_at?->format('d M Y H:i') }}</small>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="small text-muted mb-0">No corrections recorded.</p>
            @endif
        </div>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-collection me-1" aria-hidden="true"></i> Item bank ({{ $exam->questions->count() }})</span>
                @if ($exam->questions->isNotEmpty())
                    <a href="{{ route('exams.analysis', $exam) }}" class="btn btn-sm btn-outline-secondary">Item analysis</a>
                @endif
            </div>
            <div class="list-group list-group-flush">
                @forelse ($exam->questions as $question)
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between gap-2">
                            <div>
                                <div class="fw-semibold small">Q{{ $question->question_no }}. {{ $question->question_text }}</div>
                                <small class="text-muted">{{ ucfirst(str_replace('_', ' ', $question->question_type)) }} · {{ (float) $question->marks }} mark(s){{ $question->topic ? ' · '.$question->topic : '' }}</small>
                                @if ($question->options->isNotEmpty())
                                    <ul class="small mb-0 mt-1 ps-3">
                                        @foreach ($question->options as $option)
                                            <li class="{{ $option->is_correct ? 'text-success fw-semibold' : '' }}">{{ $option->label }}. {{ $option->option_text }} @if ($option->is_correct)<i class="bi bi-check2" aria-hidden="true"></i>@endif</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                            @can('question_bank.manage')
                                <form method="POST" action="{{ route('exams.questions.destroy', [$exam, $question]) }}" data-confirm="Remove this question?">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-link text-danger p-0">Remove</button>
                                </form>
                            @endcan
                        </div>
                    </div>
                @empty
                    <div class="list-group-item"><x-empty-state icon="collection">No questions added. Add questions to enable item analysis and response recording.</x-empty-state></div>
                @endforelse
            </div>
            @can('question_bank.manage')
                <div class="card-body border-top">
                    <h6 class="small fw-bold text-uppercase text-muted">Add question</h6>
                    <form method="POST" action="{{ route('exams.questions.store', $exam) }}" class="row g-2">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label">Type</label>
                            <select name="question_type" class="form-select form-select-sm" required aria-label="Type">
                                @foreach (['mcq' => 'Multiple choice', 'true_false' => 'True / False', 'short_answer' => 'Short answer', 'essay' => 'Essay', 'fill_blank' => 'Fill in the blank'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('question_type', 'mcq') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2"><label class="form-label">Marks</label><input type="number" step="0.5" min="0.5" max="100" name="marks" value="{{ old('marks', 1) }}" class="form-control form-control-sm" required aria-label="Marks"></div>
                        <div class="col-md-4"><label class="form-label">Topic</label><input name="topic" value="{{ old('topic') }}" class="form-control form-control-sm" maxlength="120" aria-label="Topic"></div>
                        <div class="col-md-3">
                            <label class="form-label">Difficulty</label>
                            <select name="difficulty_level" class="form-select form-select-sm" aria-label="Difficulty">
                                <option value="">Unspecified</option>
                                @foreach (['easy', 'medium', 'hard'] as $level)
                                    <option value="{{ $level }}" @selected(old('difficulty_level') === $level)>{{ ucfirst($level) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12"><label class="form-label">Question text *</label><textarea name="question_text" rows="2" class="form-control form-control-sm" required maxlength="3000" aria-label="Question text">{{ old('question_text') }}</textarea></div>
                        <div class="col-12">
                            <label class="form-label">Options (for multiple choice) — leave blank for non-objective questions</label>
                            <div class="row g-1">
                                @foreach (['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3, 'E' => 4, 'F' => 5] as $label => $index)
                                    <div class="col-md-6">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text">{{ $label }}</span>
                                            <input name="options[{{ $index }}][text]" class="form-control" placeholder="Option {{ $label }}" maxlength="500" aria-label="Options (for multiple choice) — leave blank for non-objective questions">
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Correct option</label>
                            <select name="correct_option" class="form-select form-select-sm" aria-label="Correct option">
                                <option value="-1">None / not applicable</option>
                                <option value="0">A (or True for True/False)</option>
                                <option value="1">B (or False for True/False)</option>
                                <option value="2">C</option>
                                <option value="3">D</option>
                                <option value="4">E</option>
                                <option value="5">F</option>
                            </select>
                        </div>
                        <div class="col-md-8 d-flex align-items-end">
                            <button class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add question</button>
                        </div>
                    </form>
                </div>
            @endcan
            @can('question_bank.manage')
                <div class="card-body border-top">
                    <h6 class="small fw-bold text-uppercase text-muted">Import Aiken multiple-choice questions</h6>
                    <p class="small text-muted mb-2">Paste questions using the Aiken format: question text, options such as <code>A)</code> or <code>A.</code>, then <code>ANSWER: B</code>. Separate questions with a blank line, or upload a UTF-8 .txt file.</p>
                    <form method="POST" action="{{ route('exams.questions.import', $exam) }}" enctype="multipart/form-data" class="row g-2">
                        @csrf
                        <div class="col-12">
                            <label class="form-label" for="aikenText">Aiken text</label>
                            <textarea name="text" id="aikenText" rows="5" class="form-control form-control-sm" maxlength="500000" placeholder="What is 2 + 2?&#10;A) 3&#10;B) 4&#10;C) 5&#10;ANSWER: B" aria-label="Aiken text">{{ old('text') }}</textarea>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="aikenFile">Or upload .txt file (max 1 MB)</label>
                            <input type="file" name="file" id="aikenFile" class="form-control form-control-sm" accept=".txt,text/plain" aria-label="Aiken text file">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="aikenMarks">Marks per question</label>
                            <input type="number" step="0.5" min="0.5" max="100" name="marks" id="aikenMarks" value="{{ old('marks', 1) }}" class="form-control form-control-sm" aria-label="Marks per question">
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <button class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-filetype-txt me-1" aria-hidden="true"></i>Import questions</button>
                        </div>
                    </form>
                </div>
            @endcan
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><i class="bi bi-clock-history me-1" aria-hidden="true"></i> Approval history</div>
            <div class="list-group list-group-flush">
                @forelse ($approvals as $approval)
                    <div class="list-group-item d-flex justify-content-between gap-2">
                        <div>
                            <div class="fw-semibold small">{{ ucfirst($approval->action) }}</div>
                            <small class="text-muted">{{ $approval->user?->name ?? 'System' }} · {{ $approval->created_at?->format('d M Y H:i') }}</small>
                            @if ($approval->remarks)
                                <div class="small text-muted">“{{ $approval->remarks }}”</div>
                            @endif
                        </div>
                        <span class="badge-soft {{ $approval->action === 'submitted' ? 'amber' : ($approval->action === 'approved' ? 'blue' : 'green') }}">{{ ucfirst($approval->action) }}</span>
                    </div>
                @empty
                    <div class="list-group-item"><x-empty-state icon="clock-history">No workflow actions yet.</x-empty-state></div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
