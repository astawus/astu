@extends('layouts.app')

@section('title', 'Record responses')
@section('header', 'Record item responses')
@section('subtitle', $exam->subject?->name.' · '.$exam->section?->gradeLevel?->name.' '.$exam->section?->name.' · '.$exam->title)

@section('actions')
    <a href="{{ route('exams.show', $exam) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to exam</a>
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label">Student</label>
                <select name="student_id" class="form-select form-select-sm" data-auto-submit aria-label="Student">
                    <option value="">Select a student…</option>
                    @foreach ($roster as $item)
                        <option value="{{ $item->id }}" @selected($student?->id == $item->id)>{{ $item->fullName() }} ({{ $item->student_number }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Load</button></div>
        </form>
    </div>
</div>

@if ($exam->questions->isEmpty())
    <div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-collection" aria-hidden="true"></i>This examination has no questions in the item bank. Add questions on the exam page first.</div></div></div>
@elseif (! $student)
    <div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-person-check" aria-hidden="true"></i>Select a student to record their responses.</div></div></div>
@else
    <form method="POST" action="{{ route('exams.responses.store', $exam) }}">
        @csrf
        <input type="hidden" name="student_id" value="{{ $student->id }}">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-ui-checks me-1" aria-hidden="true"></i> Responses for {{ $student->fullName() }}</span>
                <span class="badge-soft blue">{{ $exam->questions->count() }} question(s)</span>
            </div>
            <div class="card-body d-grid gap-4">
                @foreach ($exam->questions as $question)
                    @php($response = $existing[$question->id] ?? null)
                    <div class="border rounded p-3">
                        <div class="d-flex justify-content-between gap-2 mb-2">
                            <div class="fw-semibold">Q{{ $question->question_no }}. {{ $question->question_text }}</div>
                            <span class="badge-soft gray text-nowrap">{{ (float) $question->marks }} mk</span>
                        </div>
                        @if ($question->isObjective())
                            <div class="d-grid gap-2">
                                @foreach ($question->options as $option)
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="answers[{{ $question->id }}][option_id]" id="q{{ $question->id }}-o{{ $option->id }}" value="{{ $option->id }}" @checked(old('answers.'.$question->id.'.option_id', $response?->selected_option_id) == $option->id)>
                                        <label class="form-check-label small" for="q{{ $question->id }}-o{{ $option->id }}">{{ $option->label }}. {{ $option->option_text }}</label>
                                    </div>
                                @endforeach
                            </div>
                            @if ($response)
                                <div class="small mt-2">
                                    <span class="badge-soft {{ $response->is_correct ? 'green' : 'red' }}">{{ $response->is_correct ? 'Correct · ' : 'Incorrect · ' }}{{ (float) $response->marks_awarded }} mark(s)</span>
                                </div>
                            @endif
                        @else
                            <div class="mb-2">
                                <label class="form-label small">Submitted answer</label>
                                <textarea name="answers[{{ $question->id }}][text]" rows="2" class="form-control form-control-sm" aria-label="Submitted answer">{{ old('answers.'.$question->id.'.text', $response?->response_text) }}</textarea>
                            </div>
                            <div class="row g-2 align-items-end">
                                <div class="col-md-4">
                                    <label class="form-label small">Marks awarded (max {{ (float) $question->marks }})</label>
                                    <input type="number" step="0.01" min="0" max="{{ (float) $question->marks }}" name="answers[{{ $question->id }}][marks]" value="{{ old('answers.'.$question->id.'.marks', $response?->marks_awarded !== null ? (float) $response->marks_awarded : '') }}" class="form-control form-control-sm" aria-label="Marks awarded (max {{ (float) $question->marks }})">
                                </div>
                                @if ($response)
                                    <div class="col-md-8">
                                        <span class="badge-soft {{ $response->marks_awarded !== null ? 'blue' : 'amber' }}">Last saved: {{ $response->marks_awarded !== null ? (float) $response->marks_awarded.' mark(s)' : 'not yet scored' }}</span>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
            <div class="card-footer d-flex justify-content-between align-items-center">
                <small class="text-muted">Objective items are scored automatically on save. Written items use the marks you enter.</small>
                <button class="btn btn-sm btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save responses</button>
            </div>
        </div>
    </form>
@endif
@endsection
