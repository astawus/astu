@extends('layouts.app')

@section('title', 'New examination')
@section('header', 'New examination')
@section('subtitle', 'Define the assessment and its marking scheme. Marks are entered after creation.')

@section('actions')
    <a href="{{ route('exams.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ route('exams.store') }}" class="mx-auto iems-maxw-900">
    @csrf
    <div class="card">
        <div class="card-header"><i class="bi bi-journal-plus me-1" aria-hidden="true"></i> Examination details</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label">Title *</label>
                    <input name="title" value="{{ old('title') }}" class="form-control" required maxlength="150" placeholder="e.g. Mathematics Midterm Examination" aria-label="Title">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Type *</label>
                    <select name="type" class="form-select" required aria-label="Type">
                        @foreach ($types as $type)
                            <option value="{{ $type }}" @selected(old('type', 'midterm') === $type)>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Academic year *</label>
                    <select name="academic_year_id" class="form-select" required aria-label="Academic year">
                        @forelse ($years as $year)
                            <option value="{{ $year->id }}" @selected(old('academic_year_id', $currentYear?->id) == $year->id)>{{ $year->name }}</option>
                        @empty
                            <option value="">No academic year — create one first</option>
                        @endforelse
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Term</label>
                    <select name="academic_term_id" class="form-select" aria-label="Term">
                        <option value="">No term</option>
                        @foreach ($terms as $term)
                            <option value="{{ $term->id }}" @selected(old('academic_term_id', $currentTerm?->id) == $term->id)>{{ $term->name }} ({{ $term->academicYear?->name }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Examination date</label>
                    <input type="date" name="exam_date" value="{{ old('exam_date') }}" class="form-control" aria-label="Examination date">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Section / class *</label>
                    <select name="section_id" class="form-select" required aria-label="Section / class">
                        <option value="">Select section…</option>
                        @foreach ($sections as $section)
                            <option value="{{ $section->id }}" @selected(old('section_id') == $section->id)>{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                        @endforeach
                    </select>
                    @if ($sections->isEmpty())
                        <div class="form-text text-danger">No sections available. Ensure you are assigned to a section or have academic setup completed.</div>
                    @endif
                </div>
                <div class="col-md-4">
                    <label class="form-label">Subject *</label>
                    <select name="subject_id" class="form-select" required aria-label="Subject">
                        <option value="">Select subject…</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}" @selected(old('subject_id') == $subject->id)>{{ $subject->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Maximum marks *</label>
                    <input type="number" name="max_marks" value="{{ old('max_marks', 100) }}" min="1" max="1000" step="0.01" class="form-control" required aria-label="Maximum marks">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Pass marks *</label>
                    <input type="number" name="pass_marks" value="{{ old('pass_marks', 40) }}" min="0" max="1000" step="0.01" class="form-control" required aria-label="Pass marks">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Weight (%) *</label>
                    <input type="number" name="weight" value="{{ old('weight', 20) }}" min="0" max="100" step="0.01" class="form-control" required aria-label="Weight (%)">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Duration (minutes)</label>
                    <input type="number" name="duration_minutes" value="{{ old('duration_minutes') }}" min="1" max="600" class="form-control" aria-label="Duration (minutes)">
                </div>
                <div class="col-md-8">
                    <label class="form-label">Instructions</label>
                    <textarea name="instructions" rows="3" class="form-control" maxlength="3000" placeholder="Optional instructions shown on the exam page" aria-label="Instructions">{{ old('instructions') }}</textarea>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('exams.index') }}" class="btn btn-sm btn-outline-secondary">Cancel</a>
            <button class="btn btn-sm btn-primary" @disabled($sections->isEmpty() || $years->isEmpty())>Create examination</button>
        </div>
    </div>
</form>
@endsection
