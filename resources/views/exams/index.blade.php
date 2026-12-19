@extends('layouts.app')

@section('title', 'Examinations')
@section('header', 'Examinations')
@section('subtitle', 'Create assessments, enter marks, approve, publish and lock results.')

@section('actions')
    @can('exams.create')
        <a href="{{ route('exams.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-journal-plus me-1" aria-hidden="true"></i>New examination</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-journal-text" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['total'] }}</div><div class="stat-label">Total examinations</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon gray"><i class="bi bi-pencil" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['draft'] }}</div><div class="stat-label">Draft</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-hourglass-split" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['awaiting_approval'] }}</div><div class="stat-label">Awaiting approval</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-broadcast" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['published'] }}</div><div class="stat-label">Published</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Search</label>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Examination title" aria-label="Search">
            </div>
            <div class="col-md-2">
                <label class="form-label">Type</label>
                <select name="type" class="form-select form-select-sm" aria-label="Type">
                    <option value="">Any type</option>
                    @foreach ($types as $type)
                        <option value="{{ $type }}" @selected(request('type') === $type)>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">Any status</option>
                    @foreach (['draft', 'submitted', 'approved', 'published', 'locked'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Section</label>
                <select name="section_id" class="form-select form-select-sm" aria-label="Section">
                    <option value="">All sections</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected(request('section_id') == $section->id)>{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Subject</label>
                <select name="subject_id" class="form-select form-select-sm" aria-label="Subject">
                    <option value="">All subjects</option>
                    @foreach ($subjects as $subject)
                        <option value="{{ $subject->id }}" @selected(request('subject_id') == $subject->id)>{{ $subject->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-journal-text me-1" aria-hidden="true"></i> Examination list</span>
        <span class="badge-soft blue">{{ $exams->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th scope="col">Examination</th><th scope="col">Class</th><th scope="col">Type</th><th scope="col">Date</th><th scope="col" class="text-end">Max / pass</th><th scope="col" class="text-end">Marks</th><th scope="col">Status</th><th scope="col" class="text-end"></th></tr>
            </thead>
            <tbody>
                @forelse ($exams as $exam)
                    <tr>
                        <td>
                            <a href="{{ route('exams.show', $exam) }}" class="fw-semibold text-decoration-none">{{ $exam->title }}</a>
                            <div class="small text-muted">{{ $exam->subject?->name }} · {{ $exam->academicTerm?->name ?? $exam->academicYear?->name }}</div>
                        </td>
                        <td class="small">{{ $exam->gradeLevel?->name }} {{ $exam->section?->name }}</td>
                        <td><span class="badge-soft gray">{{ ucfirst(str_replace('_', ' ', $exam->type)) }}</span></td>
                        <td class="small">{{ $exam->exam_date?->format('d M Y') ?? 'TBA' }}</td>
                        <td class="text-end small">{{ (float) $exam->max_marks }} / {{ (float) $exam->pass_marks }}</td>
                        <td class="text-end small">{{ $exam->marks_count }}</td>
                        <td>@include('exams._status', ['exam' => $exam])</td>
                        <td class="text-end"><a href="{{ route('exams.show', $exam) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty-state"><i class="bi bi-journal-x" aria-hidden="true"></i>No examinations match this filter.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($exams->hasPages())
        <div class="card-body py-2">{{ $exams->links() }}</div>
    @endif
</div>
@endsection
