@extends('layouts.app')

@section('title', 'New course')
@section('header', 'New course')
@section('subtitle', 'Courses are created as drafts. Add lessons and assessments, then submit for publication approval.')

@section('actions')
    <a href="{{ route('lms.courses.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Courses</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ route('lms.courses.store') }}" class="mx-auto iems-maxw-980">
    @csrf
    <div class="card">
        <div class="card-header"><i class="bi bi-journal-plus me-1" aria-hidden="true"></i> Course details</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-8"><label class="form-label">Title *</label><input name="title" value="{{ old('title') }}" class="form-control" required maxlength="150" aria-label="Title"></div>
                <div class="col-md-4"><label class="form-label">Course code *</label><input name="code" value="{{ old('code') }}" class="form-control" required maxlength="40" placeholder="MATH-G9-01" aria-label="Course code"></div>
                <div class="col-md-4">
                    <label class="form-label">Category</label>
                    <select name="category_id" class="form-select" aria-label="Category">
                        <option value="">No category</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->title }}</option>
                        @endforeach
                    </select>
                    @if ($categories->isEmpty())
                        <div class="form-text">No categories yet. @can('lms.manage')<a href="{{ route('lms.categories.index') }}">Create one</a>.@endcan</div>
                    @endif
                </div>
                <div class="col-md-4">
                    <label class="form-label">Subject</label>
                    <select name="subject_id" class="form-select" aria-label="Subject">
                        <option value="">No subject</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}" @selected(old('subject_id') == $subject->id)>{{ $subject->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Grade level</label>
                    <select name="grade_level_id" class="form-select" aria-label="Grade level">
                        <option value="">All grades</option>
                        @foreach ($grades as $grade)
                            <option value="{{ $grade->id }}" @selected(old('grade_level_id') == $grade->id)>{{ $grade->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Instructor</label>
                    <select name="instructor_id" class="form-select" aria-label="Instructor">
                        <option value="">Assign later</option>
                        @foreach ($teachers as $teacher)
                            <option value="{{ $teacher->id }}" @selected(old('instructor_id') == $teacher->id)>{{ $teacher->fullName() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Course type *</label>
                    <select name="course_type" class="form-select" required aria-label="Course type">
                        @foreach ($types as $type)
                            <option value="{{ $type }}" @selected(old('course_type', 'supplementary') === $type)>{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4"><label class="form-label">Duration (hours)</label><input type="number" min="1" max="1000" name="duration_hours" value="{{ old('duration_hours') }}" class="form-control" aria-label="Duration (hours)"></div>
                <div class="col-12"><label class="form-label">Description</label><textarea name="description" rows="3" class="form-control" maxlength="5000" aria-label="Description">{{ old('description') }}</textarea></div>
                <div class="col-md-6"><label class="form-label">Learning objectives</label><textarea name="objectives" rows="3" class="form-control" maxlength="3000" aria-label="Learning objectives">{{ old('objectives') }}</textarea></div>
                <div class="col-md-6"><label class="form-label">Prerequisites</label><textarea name="prerequisites" rows="3" class="form-control" maxlength="2000" aria-label="Prerequisites">{{ old('prerequisites') }}</textarea></div>
                <div class="col-md-4">
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="is_free" value="1" id="isFree" @checked(old('is_free'))>
                        <label class="form-check-label" for="isFree">This course is free</label>
                    </div>
                </div>
                <div class="col-md-4"><label class="form-label">Price (ETB)</label><input type="number" step="0.01" min="0" max="1000000" name="price" value="{{ old('price') }}" class="form-control" placeholder="0.00" aria-label="Price (ETB)"></div>
                <div class="col-md-4">
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="optional_pricing_enabled" value="1" id="optionalPricingEnabled" @checked(old('optional_pricing_enabled'))>
                        <label class="form-check-label" for="optionalPricingEnabled">Bill this optional course independently</label>
                    </div>
                    <div class="form-text">Creates an optional-course invoice using this course price instead of the general LMS access fee.</div>
                </div>
                <div class="col-md-4">
                    <div class="alert alert-light border small mb-0">
                        Paid courses require a pending invoice to be paid and verified before enrolment. Default LMS access fee: <strong>{{ number_format($defaultFee, 2) }} ETB</strong> (configured in school settings). Optional/public courses enabled for independent pricing use the course price.
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('lms.courses.index') }}" class="btn btn-sm btn-outline-secondary">Cancel</a>
            <button class="btn btn-sm btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Create draft course</button>
        </div>
    </div>
</form>
@endsection
