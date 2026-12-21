@extends('layouts.app')

@section('title', 'Manage library catalogue')
@section('header', 'Manage library catalogue')
@section('subtitle', 'Add physical titles and copies, assign barcodes and print barcode/QR labels.')

@section('actions')
    <a href="{{ route('library.labels.pdf') }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>All labels (PDF)</a>
    <a href="{{ route('library.catalogue.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Catalogue</a>
    @can('library.loans.manage')
        <a href="{{ route('library.circulation.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Circulation</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-4"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-journal-text" aria-hidden="true"></i></div><div><div class="stat-value">{{ $titles->count() }}</div><div class="stat-label">Titles</div></div></div></div>
    <div class="col-sm-4"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $availableCopies }}</div><div class="stat-label">Available copies</div></div></div></div>
    <div class="col-sm-4"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-upc-scan" aria-hidden="true"></i></div><div><div class="stat-value">{{ $totalCopies }}</div><div class="stat-label">Total copies</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Add library title</div>
    <div class="card-body">
        <form method="POST" action="{{ route('library.titles.store') }}" class="row g-2">
            @csrf
            <div class="col-md-4">
                <label class="form-label">Title *</label>
                <input name="title" value="{{ old('title') }}" class="form-control form-control-sm" required maxlength="200" aria-label="Title">
            </div>
            <div class="col-md-4">
                <label class="form-label">Author</label>
                <input name="author" value="{{ old('author') }}" class="form-control form-control-sm" maxlength="150" aria-label="Author">
            </div>
            <div class="col-md-4">
                <label class="form-label">Publisher</label>
                <input name="publisher" value="{{ old('publisher') }}" class="form-control form-control-sm" maxlength="150" aria-label="Publisher">
            </div>
            <div class="col-md-2">
                <label class="form-label">ISBN</label>
                <input name="isbn" value="{{ old('isbn') }}" class="form-control form-control-sm" maxlength="40" aria-label="ISBN">
            </div>
            <div class="col-md-2">
                <label class="form-label">Category</label>
                <input name="category" value="{{ old('category') }}" class="form-control form-control-sm" maxlength="80" placeholder="Textbook, Reference..." aria-label="Category">
            </div>
            <div class="col-md-2">
                <label class="form-label">Loan days</label>
                <input type="number" min="1" max="120" name="loan_days" value="{{ old('loan_days', 14) }}" class="form-control form-control-sm" aria-label="Loan days">
            </div>
            <div class="col-md-2">
                <label class="form-label">Max renewals</label>
                <input type="number" min="0" max="10" name="max_renews" value="{{ old('max_renews', 2) }}" class="form-control form-control-sm" aria-label="Max renewals">
            </div>
            <div class="col-md-2">
                <label class="form-label">Fine / day (ETB)</label>
                <input type="number" step="0.01" min="0" max="1000" name="fine_per_day" value="{{ old('fine_per_day', 5) }}" class="form-control form-control-sm" aria-label="Fine / day (ETB)">
            </div>
            <div class="col-md-2">
                <label class="form-label">Replacement fee (ETB)</label>
                <input type="number" step="0.01" min="0" max="100000" name="replacement_fee" value="{{ old('replacement_fee', 0) }}" class="form-control form-control-sm" aria-label="Replacement fee (ETB)">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <div class="form-check mb-1">
                    <input type="checkbox" name="accrue_fines_daily" value="1" id="accrue_fines_daily" class="form-check-input" @checked(old('accrue_fines_daily')) aria-label="Accrue overdue fines daily">
                    <label class="form-check-label small" for="accrue_fines_daily">Accrue fines daily</label>
                </div>
            </div>
            <div class="col-md-2 d-grid align-self-end">
                <button class="btn btn-sm btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Add title</button>
            </div>
            <div class="col-12">
                <label class="form-label">Description</label>
                <textarea name="description" rows="2" class="form-control form-control-sm" maxlength="2000" aria-label="Description">{{ old('description') }}</textarea>
            </div>
        </form>
    </div>
</div>

@forelse ($titles as $title)
    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="fw-semibold">{{ $title->title }}</span>
                <span class="small text-muted ms-1">{{ $title->author ?: 'Unknown author' }}</span>
                <span class="badge-soft gray ms-1">{{ $title->copies_count }} copy/copies</span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('library.labels.pdf', ['title_id' => $title->id]) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Title labels (PDF)</a>
                <form method="POST" action="{{ route('library.titles.destroy', $title) }}" data-confirm="Remove this title from the catalogue?">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Remove title</button>
                </form>
            </div>
        </div>
        <div class="card-body">
            <div class="small text-muted mb-2">
                ISBN: {{ $title->isbn ?: '-' }}
                - Category: {{ $title->category ?: 'General' }}
                - Loan period: {{ $title->loan_days }} day(s)
                - Renewals: {{ $title->max_renews }}
                - Late fine: {{ number_format((float) $title->fine_per_day, 2) }} ETB/day
                - Replacement fee: {{ number_format((float) $title->replacement_fee, 2) }} ETB
                - Daily accrual: {{ $title->accrue_fines_daily ? 'Enabled' : 'Disabled' }}
            </div>
            @if ($title->description)
                <p class="small text-muted">{{ $title->description }}</p>
            @endif

            <form method="POST" action="{{ route('library.copies.store', $title) }}" class="row g-2 align-items-end mb-3">
                @csrf
                <div class="col-md-4">
                    <label class="form-label">Barcode (optional)</label>
                    <input name="barcode" value="{{ old('barcode') }}" class="form-control form-control-sm" maxlength="60" placeholder="Leave blank to auto-generate" aria-label="Barcode (optional)">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Shelf location</label>
                    <input name="shelf_location" value="{{ old('shelf_location') }}" class="form-control form-control-sm" maxlength="80" placeholder="e.g. A-2" aria-label="Shelf location">
                </div>
                <div class="col-md-4 d-grid">
                    <button class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add copy</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th scope="col">Barcode</th><th scope="col">Shelf</th><th scope="col">Status</th><th scope="col">Set status</th><th scope="col" class="text-end">Actions</th></tr></thead>
                    <tbody>
                        @forelse ($title->copies as $copy)
                            <tr>
                                <td><code>{{ $copy->barcode }}</code></td>
                                <td class="small">{{ $copy->shelf_location ?: '-' }}</td>
                                <td>
                                    <span class="badge-soft {{ ['available' => 'green', 'on_loan' => 'amber', 'lost' => 'red', 'damaged' => 'red', 'withdrawn' => 'gray'][$copy->status] ?? 'gray' }}">{{ $copy->statusLabel() }}</span>
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('library.copies.status', $copy) }}" class="d-flex gap-1" data-confirm="Change the status of copy {{ $copy->barcode }}?">
                                        @csrf
                                        <select name="status" class="form-select form-select-sm" required aria-label="New status for copy {{ $copy->barcode }}">
                                            @if ($copy->status === \App\Models\LibraryCopy::STATUS_ON_LOAN)
                                                <option value="lost">Mark lost</option>
                                            @else
                                                @foreach (\App\Models\LibraryCopy::MANUAL_STATUSES as $status)
                                                    @if ($status !== $copy->status)
                                                        <option value="{{ $status }}">{{ \App\Models\LibraryCopy::STATUSES[$status] }}</option>
                                                    @endif
                                                @endforeach
                                            @endif
                                        </select>
                                        <button class="btn btn-sm btn-outline-secondary" aria-label="Update status for copy {{ $copy->barcode }}">Set</button>
                                    </form>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <a href="{{ route('library.copies.label', $copy) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-upc-scan me-1" aria-hidden="true"></i>Label</a>
                                        <form method="POST" action="{{ route('library.copies.destroy', $copy) }}" data-confirm="Delete this copy?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete copy {{ $copy->barcode }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted small">No copies have been added yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@empty
    <div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-journal-plus" aria-hidden="true"></i>No library titles yet. Add the first title above.</div></div></div>
@endforelse
@endsection
