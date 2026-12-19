@extends('layouts.app')

@section('title', 'E-library')
@section('header', 'E-library')
@section('subtitle', 'Shared learning materials for students, teachers and staff.')

@section('actions')
    <a href="{{ route('lms.courses.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Courses</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

@if ($canManage)
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-cloud-upload me-1" aria-hidden="true"></i> Upload material</div>
        <div class="card-body">
            <form method="POST" action="{{ route('lms.library.store') }}" enctype="multipart/form-data" class="row g-2">
                @csrf
                <div class="col-md-5"><label class="form-label">Title *</label><input name="title" value="{{ old('title') }}" class="form-control form-control-sm" required maxlength="200" aria-label="Title"></div>
                <div class="col-md-3"><label class="form-label">Category</label><input name="category" value="{{ old('category') }}" class="form-control form-control-sm" maxlength="80" placeholder="Past papers, notes…" aria-label="Category"></div>
                <div class="col-md-4"><label class="form-label">File *</label><input type="file" name="file" class="form-control form-control-sm" required accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.jpg,.jpeg,.png,.mp4" aria-label="File"></div>
                <div class="col-md-4">
                    <label class="form-label">Course</label>
                    <select name="course_id" class="form-select form-select-sm" aria-label="Course">
                        <option value="">No course</option>
                        @foreach ($courses as $course)
                            <option value="{{ $course->id }}" @selected(old('course_id') == $course->id)>{{ $course->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Subject</label>
                    <select name="subject_id" class="form-select form-select-sm" aria-label="Subject">
                        <option value="">No subject</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}" @selected(old('subject_id') == $subject->id)>{{ $subject->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Grade</label>
                    <select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade">
                        <option value="">All grades</option>
                        @foreach ($grades as $grade)
                            <option value="{{ $grade->id }}" @selected(old('grade_level_id') == $grade->id)>{{ $grade->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-10"><label class="form-label">Description</label><input name="description" value="{{ old('description') }}" class="form-control form-control-sm" maxlength="3000" aria-label="Description"></div>
                <div class="col-md-2 d-grid align-self-end"><button class="btn btn-sm btn-primary">Upload</button></div>
            </form>
        </div>
    </div>
@endif

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label">Search</label><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Title or description" aria-label="Search"></div>
            <div class="col-md-3">
                <label class="form-label">Category</label>
                <select name="category" class="form-select form-select-sm" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Grade</label>
                <select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade">
                    <option value="">All grades</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}" @selected(request('grade_level_id') == $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-book me-1" aria-hidden="true"></i> Library materials</span>
        <span class="badge-soft blue">{{ $materials->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Material</th><th scope="col">Context</th><th scope="col" class="text-end">Size</th><th scope="col" class="text-end">Downloads</th><th scope="col">Uploaded</th><th scope="col" class="text-end"></th></tr></thead>
            <tbody>
                @forelse ($materials as $material)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $material->title }}</div>
                            <small class="text-muted">{{ \Illuminate\Support\Str::limit($material->description ?? 'No description', 90) }}</small>
                            @if ($material->category)<span class="badge-soft gray ms-1">{{ $material->category }}</span>@endif
                        </td>
                        <td class="small">
                            {{ $material->course?->title ?? 'General' }}
                            <div class="text-muted">{{ $material->subject?->name }}{{ $material->gradeLevel ? ' · '.$material->gradeLevel->name : '' }}</div>
                        </td>
                        <td class="text-end small">{{ $material->size_bytes ? number_format($material->size_bytes / 1024, 1).' KB' : '—' }}</td>
                        <td class="text-end">{{ $material->download_count }}</td>
                        <td class="small">{{ $material->created_at?->format('d M Y') }}<div class="text-muted">{{ $material->uploader?->name }}</div></td>
                        <td class="text-end"><a href="{{ route('lms.library.download', $material) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-download me-1" aria-hidden="true"></i>Download</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-book" aria-hidden="true"></i>No library materials match this filter.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($materials->hasPages())
        <div class="card-body py-2">{{ $materials->links() }}</div>
    @endif
</div>
@endsection
