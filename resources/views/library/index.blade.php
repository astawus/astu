@extends('layouts.app')

@section('title', 'Library catalogue')
@section('header', 'Library catalogue')
@section('subtitle', 'Search physical books, check copy availability and track your borrowed titles.')

@section('actions')
    @can('library.catalogue.manage')
        <a href="{{ route('library.catalogue.manage') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-gear me-1" aria-hidden="true"></i>Manage catalogue</a>
    @endcan
    @can('library.loans.manage')
        <a href="{{ route('library.circulation.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Circulation</a>
    @endcan
    <a href="{{ route('lms.library.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-book me-1" aria-hidden="true"></i>E-library</a>
@endsection

@section('content')
@if ($myLoans->isNotEmpty())
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-journal-bookmark me-1" aria-hidden="true"></i> My borrowed books</span>
            <span class="badge-soft blue">{{ $myLoans->count() }} active</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th scope="col">Title</th><th scope="col">Barcode</th><th scope="col">Due date</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @foreach ($myLoans as $loan)
                        <tr>
                            <td class="fw-semibold small">{{ $loan->copy?->title?->title ?? 'Unknown title' }}</td>
                            <td class="small"><code>{{ $loan->copy?->barcode }}</code></td>
                            <td class="small">{{ $loan->due_date?->format('d M Y') }}</td>
                            <td>
                                @if ($loan->isOverdue())
                                    <span class="badge-soft red">Overdue {{ $loan->daysOverdue() }} day(s) - est. fine {{ number_format($loan->estimatedFine(), 2) }} ETB</span>
                                @else
                                    <span class="badge-soft green">On loan</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('library.catalogue.index') }}" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label">Search</label>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Title, author, publisher, ISBN or category" aria-label="Search">
            </div>
            <div class="col-md-4">
                <label class="form-label">Category</label>
                <select name="category" class="form-select form-select-sm" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-sm btn-primary flex-grow-1">Filter</button>
                <a href="{{ route('library.catalogue.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-4">
    @forelse ($titles as $title)
        <div class="col-md-6 col-xl-4">
            <div class="card h-100">
                <div class="card-body d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <span class="badge-soft blue">{{ $title->category ?: 'General' }}</span>
                        <span class="badge-soft {{ $title->available_copies_count > 0 ? 'green' : 'red' }}">{{ $title->available_copies_count }} / {{ $title->total_copies_count }} available</span>
                    </div>
                    <h6 class="fw-semibold mb-1">{{ $title->title }}</h6>
                    <div class="small text-muted">
                        {{ $title->author ?: 'Unknown author' }}
                        @if ($title->publisher)
                            - {{ $title->publisher }}
                        @endif
                    </div>
                    <p class="small text-muted mt-2 mb-3">{{ \Illuminate\Support\Str::limit($title->description ?: 'No description provided.', 150) }}</p>
                    <div class="mt-auto small text-muted">
                        <div>ISBN: {{ $title->isbn ?: '-' }}</div>
                        <div>Loan period: {{ $title->loan_days }} day(s)</div>
                        <div>Late fine: {{ number_format((float) $title->fine_per_day, 2) }} ETB per day</div>
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-journal-bookmark" aria-hidden="true"></i>No physical library titles match this filter.</div></div></div>
        </div>
    @endforelse
</div>

@if ($titles->hasPages())
    <div class="mt-3">{{ $titles->links() }}</div>
@endif
@endsection
