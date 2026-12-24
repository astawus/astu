@extends('layouts.app')

@section('title', 'Announcements')
@section('header', 'Announcements')
@section('subtitle', 'School-wide notices targeted by audience. Public announcements appear on the school website.')

@section('actions')
    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#announcementModal"><i class="bi bi-megaphone me-1" aria-hidden="true"></i>New announcement</button>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-megaphone" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['total'] }}</div><div class="stat-label">Announcements</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-broadcast" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['published'] }}</div><div class="stat-label">Published</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon gray"><i class="bi bi-pencil" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['drafts'] }}</div><div class="stat-label">Drafts</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-globe" aria-hidden="true"></i></div><div><div class="stat-value">{{ $stats['public'] }}</div><div class="stat-label">Public and published</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Audience</label>
                <select name="audience" class="form-select form-select-sm" data-auto-submit aria-label="Audience">
                    <option value="">All audiences</option>
                    @foreach ($audiences as $audience)
                        <option value="{{ $audience }}" @selected(request('audience') === $audience)>{{ ucfirst($audience) }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-list-ul me-1" aria-hidden="true"></i> Announcement list</span>
        <span class="badge-soft blue">{{ $announcements->total() }}</span>
    </div>
    <div class="list-group list-group-flush">
        @forelse ($announcements as $announcement)
            <div class="list-group-item">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="fw-semibold">{{ $announcement->title }}</span>
                            <span class="badge-soft gray text-capitalize">{{ $announcement->audience }}</span>
                            <span class="badge-soft {{ $announcement->is_published ? 'green' : 'amber' }}">{{ $announcement->is_published ? 'Published' : 'Draft' }}</span>
                        </div>
                        <div class="small text-muted mt-1">
                            By {{ $announcement->author?->name ?? 'System' }} · {{ $announcement->publish_at?->format('d M Y H:i') ?? 'Not scheduled' }}
                            @if ($announcement->expires_at) · expires {{ $announcement->expires_at->format('d M Y') }} @endif
                        </div>
                        <div class="small mt-2 text-muted iems-pre-line">{{ $announcement->body }}</div>
                    </div>
                    <div class="d-flex gap-1 align-items-start">
                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#edit-{{ $announcement->id }}">Edit</button>
                        <form method="POST" action="{{ route('announcements.destroy', $announcement) }}" data-confirm="Delete this announcement?">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </div>
                </div>

                <div class="modal fade text-start" id="edit-{{ $announcement->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-lg">
                        <form method="POST" action="{{ route('announcements.update', $announcement) }}" class="modal-content">
                            @csrf @method('PUT')
                            <div class="modal-header"><h5 class="modal-title">Edit announcement</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                            <div class="modal-body row g-3">
                                <div class="col-md-8"><label class="form-label">Title *</label><input name="title" value="{{ $announcement->title }}" class="form-control" required maxlength="150" aria-label="Title"></div>
                                <div class="col-md-4">
                                    <label class="form-label">Audience *</label>
                                    <select name="audience" class="form-select" required aria-label="Audience">
                                        @foreach ($audiences as $audience)
                                            <option value="{{ $audience }}" @selected($announcement->audience === $audience)>{{ ucfirst($audience) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6"><label class="form-label">Publish at</label><input type="datetime-local" name="publish_at" value="{{ $announcement->publish_at?->format('Y-m-d\TH:i') }}" class="form-control" aria-label="Publish at"></div>
                                <div class="col-md-6"><label class="form-label">Expires at</label><input type="datetime-local" name="expires_at" value="{{ $announcement->expires_at?->format('Y-m-d\TH:i') }}" class="form-control" aria-label="Expires at"></div>
                                <div class="col-12"><label class="form-label">Body *</label><textarea name="body" rows="6" class="form-control" required maxlength="5000" aria-label="Body">{{ $announcement->body }}</textarea></div>
                                <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_published" value="1" id="pub-{{ $announcement->id }}" @checked($announcement->is_published)><label class="form-check-label" for="pub-{{ $announcement->id }}">Published</label></div></div>
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Save changes</button></div>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="list-group-item"><div class="empty-state"><i class="bi bi-megaphone" aria-hidden="true"></i>No announcements yet.</div></div>
        @endforelse
    </div>
    @if ($announcements->hasPages())
        <div class="card-body py-2">{{ $announcements->links() }}</div>
    @endif
</div>

<div class="modal fade" id="announcementModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('announcements.store') }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">New announcement</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body row g-3">
                <div class="col-md-8"><label class="form-label">Title *</label><input name="title" value="{{ old('title') }}" class="form-control" required maxlength="150" aria-label="Title"></div>
                <div class="col-md-4">
                    <label class="form-label">Audience *</label>
                    <select name="audience" class="form-select" required aria-label="Audience">
                        @foreach ($audiences as $audience)
                            <option value="{{ $audience }}" @selected(old('audience', 'all') === $audience)>{{ ucfirst($audience) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6"><label class="form-label">Publish at (blank = now)</label><input type="datetime-local" name="publish_at" value="{{ old('publish_at') }}" class="form-control" aria-label="Publish at (blank = now)"></div>
                <div class="col-md-6"><label class="form-label">Expires at</label><input type="datetime-local" name="expires_at" value="{{ old('expires_at') }}" class="form-control" aria-label="Expires at"></div>
                <div class="col-12"><label class="form-label">Body *</label><textarea name="body" rows="6" class="form-control" required maxlength="5000" aria-label="Body">{{ old('body') }}</textarea></div>
                <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_published" value="1" id="newPublished" @checked(old('is_published', true))><label class="form-check-label" for="newPublished">Publish immediately</label></div></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-primary">Create announcement</button></div>
        </form>
    </div>
</div>
@endsection
