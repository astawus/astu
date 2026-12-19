@extends('layouts.app')

@section('title', 'Discussions - '.$course->title)
@section('header', 'Course discussions')
@section('subtitle', $course->title.' - '.$discussions->total().' thread(s)')

@section('actions')
    <a href="{{ route('lms.courses.show', $course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Course overview</a>
    @if ($canManage)
        <a href="{{ route('lms.courses.learn', $course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-play-circle me-1" aria-hidden="true"></i>Learning space</a>
    @endif
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-chat-square-plus me-1" aria-hidden="true"></i> Start a discussion</div>
    <div class="card-body">
        <form method="POST" action="{{ route('lms.discussions.store', $course) }}" class="row g-2">
            @csrf
            <div class="col-md-8">
                <label class="form-label">Title *</label>
                <input name="title" value="{{ old('title') }}" class="form-control form-control-sm" required maxlength="150" placeholder="What would you like to discuss?" aria-label="Title">
            </div>
            @if ($canModerate)
                <div class="col-md-4 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="is_announcement" value="1" id="discussionAnnouncement">
                        <label class="form-check-label small" for="discussionAnnouncement">Mark as announcement</label>
                    </div>
                </div>
            @endif
            <div class="col-12">
                <label class="form-label">Message *</label>
                <textarea name="body" rows="3" class="form-control form-control-sm" required maxlength="5000" aria-label="Message">{{ old('body') }}</textarea>
            </div>
            <div class="col-12 d-flex justify-content-end">
                <button class="btn btn-sm btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Post discussion</button>
            </div>
        </form>
    </div>
</div>

@forelse ($discussions as $discussion)
    <div class="card mb-3 {{ $discussion->status === 'hidden' ? 'border-warning' : '' }}">
        <div class="card-header d-flex justify-content-between align-items-start gap-2">
            <div>
                <div class="fw-semibold">
                    @if ($discussion->is_announcement)
                        <span class="badge-soft amber me-1"><i class="bi bi-megaphone me-1" aria-hidden="true"></i>Announcement</span>
                    @endif
                    {{ $discussion->title }}
                </div>
                <div class="small text-muted">{{ $discussion->user?->name ?? 'Unknown user' }} - {{ $discussion->created_at?->format('d M Y H:i') }}</div>
            </div>
            <div class="d-flex align-items-center gap-2">
                @if ($discussion->status === 'hidden')
                    <span class="badge-soft red">Hidden</span>
                @endif
                @can('discussions.moderate')
                    <form method="POST" action="{{ route('lms.discussions.moderate', $discussion) }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-secondary">{{ $discussion->status === 'hidden' ? 'Restore' : 'Hide' }}</button>
                    </form>
                @endcan
            </div>
        </div>
        <div class="card-body">
            <div class="mb-3 iems-pre-line">{{ $discussion->body }}</div>

            @if ($discussion->replies->isNotEmpty())
                <div class="border-start ps-3 mb-3 d-grid gap-2">
                    @foreach ($discussion->replies as $reply)
                        <div class="small">
                            <span class="fw-semibold">{{ $reply->user?->name ?? 'Unknown user' }}</span>
                            <span class="text-muted">{{ $reply->created_at?->format('d M Y H:i') }}</span>
                            @if ($reply->status === 'hidden')
                                <span class="badge-soft red ms-1">Hidden</span>
                            @endif
                            <div class="iems-pre-line">{{ $reply->body }}</div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($discussion->status === 'visible')
                <form method="POST" action="{{ route('lms.discussions.reply', $discussion) }}" class="row g-2">
                    @csrf
                    <div class="col-md-10">
                        <textarea name="body" rows="2" class="form-control form-control-sm" required maxlength="5000" placeholder="Write a reply" aria-label="Reply to {{ $discussion->title }}"></textarea>
                    </div>
                    <div class="col-md-2 d-grid align-self-end">
                        <button class="btn btn-sm btn-outline-primary">Reply</button>
                    </div>
                </form>
            @endif
        </div>
    </div>
@empty
    <div class="card">
        <div class="card-body">
            <div class="empty-state"><i class="bi bi-chat-dots" aria-hidden="true"></i>No discussions yet. Start the first thread above.</div>
        </div>
    </div>
@endforelse

@if ($discussions->hasPages())
    <div class="mt-3">{{ $discussions->links() }}</div>
@endif
@endsection
