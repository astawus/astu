@extends('layouts.app')

@section('title', 'Messages')
@section('header', 'Messages')
@section('subtitle', 'School-internal conversations with teachers, staff, students and guardians.')

@section('actions')
    <a href="{{ route('messages.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>New message</a>
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label class="form-label">Search conversations</label>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Subject or message text" aria-label="Search conversations">
            </div>
            <div class="col-md-3"><button class="btn btn-sm btn-primary"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button></div>
            <div class="col-md-3 text-md-end small text-muted">{{ $unreadTotal }} unread message(s)</div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-chat-dots me-1" aria-hidden="true"></i> Conversations</span>
        <span class="badge-soft blue">{{ $threads->total() }}</span>
    </div>
    <div class="list-group list-group-flush">
        @forelse ($threads as $thread)
            @php($unread = (int) ($unreadByThread[$thread->id] ?? 0))
            <a href="{{ route('messages.show', $thread) }}" class="list-group-item list-group-item-action">
                <div class="d-flex justify-content-between gap-3">
                    <div class="min-w-0">
                        <div class="d-flex align-items-center gap-2">
                            <span class="fw-semibold">{{ $thread->subject }}</span>
                            @if ($unread > 0)
                                <span class="badge text-bg-primary">{{ $unread }} new</span>
                            @endif
                        </div>
                        <div class="small text-muted text-truncate">
                            {{ $thread->latestMessage?->sender?->name ?? 'System' }}:
                            {{ \Illuminate\Support\Str::limit($thread->latestMessage?->body ?? 'No messages yet', 120) }}
                        </div>
                        <div class="small text-muted mt-1">
                            Participants:
                            {{ $thread->participants->take(4)->pluck('name')->implode(', ') }}{{ $thread->participants->count() > 4 ? ' +'.($thread->participants->count() - 4).' more' : '' }}
                        </div>
                    </div>
                    <div class="text-end small text-muted text-nowrap">
                        {{ $thread->last_message_at?->diffForHumans() ?? $thread->created_at?->diffForHumans() }}
                    </div>
                </div>
            </a>
        @empty
            <div class="list-group-item"><div class="empty-state"><i class="bi bi-chat-dots" aria-hidden="true"></i>No conversations yet. Start one with the New message button.</div></div>
        @endforelse
    </div>
    @if ($threads->hasPages())
        <div class="card-body py-2">{{ $threads->links() }}</div>
    @endif
</div>
@endsection
