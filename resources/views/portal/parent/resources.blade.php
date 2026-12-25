@extends('layouts.app')

@section('title', 'Learning resources · '.$student->fullName())
@section('header', $student->fullName().' — learning resources')
@section('subtitle', 'Available e-library materials and physical library loan history for this child.')

@section('actions')
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('portal.parent.learning', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-graph-up-arrow me-1" aria-hidden="true"></i>Learning engagement</a>
@endsection

@section('content')
@include('portal.parent._nav', ['student' => $student])

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-collection" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['materials_total'] }}</div><div class="stat-label">Available e-library materials</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-book" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['active_loans'] }}</div><div class="stat-label">Active library loans</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon {{ $summary['overdue_loans'] > 0 ? 'red' : 'green' }}"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['overdue_loans'] }}</div><div class="stat-label">Overdue loans</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-arrow-return-left" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['returned_loans'] }}</div><div class="stat-label">Returned loans</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-collection me-1" aria-hidden="true"></i> E-library materials for this child</span>
        <span class="badge-soft blue">{{ $materials->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Material</th>
                    <th scope="col">Category</th>
                    <th scope="col">Course / subject</th>
                    <th scope="col">Grade</th>
                    <th scope="col">Type</th>
                    <th scope="col" class="text-end">School downloads</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($materials as $material)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $material->title }}</div>
                            @if ($material->description)
                                <div class="small text-muted">{{ \Illuminate\Support\Str::limit($material->description, 100) }}</div>
                            @endif
                            @can('lms.view')
                                <a href="{{ route('lms.library.download', $material) }}" class="btn btn-sm btn-outline-primary mt-1"><i class="bi bi-download me-1" aria-hidden="true"></i>Download</a>
                            @endcan
                        </td>
                        <td class="small text-capitalize">{{ str_replace('_', ' ', $material->category ?? 'General') }}</td>
                        <td class="small">{{ $material->course?->title ?? $material->subject?->name ?? 'General resource' }}</td>
                        <td class="small">{{ $material->gradeLevel?->name ?? 'All grades' }}</td>
                        <td class="small">{{ $material->mime_type ?? 'File' }}</td>
                        <td class="text-end small">{{ number_format((int) $material->download_count) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-collection" aria-hidden="true"></i>No active e-library materials match this child's courses, subjects or grade yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($materials->hasPages())
        <div class="card-body py-2">{{ $materials->links() }}</div>
    @endif
    <div class="card-body small text-muted border-top">
        Materials matched to the child's course, subject or grade level are listed together with school-wide resources. Students download materials from their own accounts; parent accounts can review what is available.
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-book me-1" aria-hidden="true"></i> Physical library loans</span>
        <span class="badge-soft {{ $summary['estimated_fine'] > 0 ? 'red' : 'green' }}">Estimated overdue fine {{ number_format($summary['estimated_fine'], 2) }} ETB</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Title / barcode</th>
                    <th scope="col">Borrowed</th>
                    <th scope="col">Due</th>
                    <th scope="col">Returned</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Estimated fine</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($loans as $loan)
                    <tr>
                        <td>
                            <div class="fw-semibold small">{{ $loan->copy?->title?->title ?? 'Removed title' }}</div>
                            <div class="small text-muted">{{ $loan->copy?->barcode ?? '—' }}</div>
                        </td>
                        <td class="small text-nowrap">{{ $loan->borrowed_at?->format('d M Y') ?? '—' }}</td>
                        <td class="small text-nowrap">{{ $loan->due_date?->format('d M Y') ?? '—' }}</td>
                        <td class="small text-nowrap">{{ $loan->returned_at?->format('d M Y') ?? '—' }}</td>
                        <td>
                            <span class="badge-soft {{ $loan->status === \App\Models\LibraryLoan::STATUS_RETURNED ? 'green' : ($loan->status === \App\Models\LibraryLoan::STATUS_LOST ? 'red' : ($loan->isOverdue() ? 'red' : 'blue')) }}">{{ $loan->statusLabel() }}</span>
                        </td>
                        <td class="text-end small">{{ $loan->status === \App\Models\LibraryLoan::STATUS_BORROWED && $loan->isOverdue() ? number_format($loan->estimatedFine(), 2) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-book" aria-hidden="true"></i>No library loans recorded for this child.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body small text-muted border-top">Only the 20 most recent loans are displayed. Overdue fines are estimates until the librarian records a return or raises a fine invoice.</div>
</div>
@endsection
