@extends('layouts.app')

@section('title', 'Course categories')
@section('header', 'Course categories')
@section('subtitle', 'Organise the LMS catalogue with hierarchical categories.')

@section('actions')
    <a href="{{ route('lms.courses.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Courses</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-lg-4">
        @can('lms.manage')
            <div class="card">
                <div class="card-header"><i class="bi bi-tag me-1" aria-hidden="true"></i> New category</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('lms.categories.store') }}" class="row g-3">
                        @csrf
                        <div class="col-12"><label class="form-label">Title *</label><input name="title" value="{{ old('title') }}" class="form-control form-control-sm" required maxlength="120" aria-label="Title"></div>
                        <div class="col-12"><label class="form-label">Code</label><input name="code" value="{{ old('code') }}" class="form-control form-control-sm" maxlength="40" placeholder="STEM" aria-label="Code"></div>
                        <div class="col-12">
                            <label class="form-label">Parent category</label>
                            <select name="parent_id" class="form-select form-select-sm" aria-label="Parent category">
                                <option value="">Top level</option>
                                @foreach ($parents as $parent)
                                    <option value="{{ $parent->id }}" @selected(old('parent_id') == $parent->id)>{{ $parent->title }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12"><label class="form-label">Icon (Bootstrap Icons class)</label><input name="icon" value="{{ old('icon') }}" class="form-control form-control-sm" maxlength="40" placeholder="bi-book" aria-label="Icon (Bootstrap Icons class)"></div>
                        <div class="col-12"><label class="form-label">Description</label><textarea name="description" rows="3" class="form-control form-control-sm" maxlength="1000" aria-label="Description">{{ old('description') }}</textarea></div>
                        <div class="col-12 d-grid"><button class="btn btn-sm btn-primary">Create category</button></div>
                    </form>
                </div>
            </div>
        @endcan
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-tags me-1" aria-hidden="true"></i> Categories</span>
                <span class="badge-soft blue">{{ $categories->count() }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th scope="col">Category</th><th scope="col">Parent</th><th scope="col" class="text-end">Courses</th><th scope="col">Status</th><th scope="col" class="text-end"></th></tr></thead>
                    <tbody>
                        @forelse ($categories as $category)
                            <tr>
                                <td>
                                    <div class="fw-semibold">
                                        @if ($category->icon)<i class="bi {{ $category->icon }} me-1" aria-hidden="true"></i>@endif
                                        {{ $category->title }}
                                    </div>
                                    <small class="text-muted">{{ $category->code ?? 'No code' }}{{ $category->description ? ' · '.\Illuminate\Support\Str::limit($category->description, 60) : '' }}</small>
                                </td>
                                <td class="small">{{ $category->parent?->title ?? 'Top level' }}</td>
                                <td class="text-end">{{ $category->courses_count }}</td>
                                <td><span class="badge-soft {{ $category->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($category->status) }}</span></td>
                                <td class="text-end">
                                    @can('lms.manage')
                                        <form method="POST" action="{{ route('lms.categories.destroy', $category) }}" data-confirm="Delete this category?">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-link text-danger p-0">Delete</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty-state"><i class="bi bi-tags" aria-hidden="true"></i>No categories yet.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
