@extends('layouts.app')

@section('title', 'Message oversight')
@section('header', 'Message oversight')
@section('subtitle', 'Review school-internal conversations for this school. Requires the messages.oversight permission; every school remains isolated.')

@section('actions')
    <a href="{{ route('messages.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>My messages</a>
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label class="form-label">Search conversations</label>
                <input type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Subject, message text or creator name" aria-label="Search conversations">
            </div>
            <div class="col-md-3"><button class="btn btn-sm btn-primary"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button></div>
            <div class="col-md-3 text-md-end small text-muted">{{ $threads->total() }} conversation(s)</div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-shield-check me-1" aria-hidden="true"></i> School conversations</span>
        <span class="badge-soft blue">{{ $threads->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Subject</th>
                    <th scope="col">Created by</th>
                    <th scope="col">Participants</th>
                    <th scope="col">Messages</th>
                    <th scope="col">Last activity</th>
                    <th scope="col"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($threads as $thread)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $thread->subject }}</div>
                            <div class="small text-muted">
                                {{ $thread->latestMessage?->sender?->name ?? 'System' }}:
                                {{ \Illuminate\Support\Str::limit($thread->latestMessage?->body ?? 'No messages yet', 90) }}
                            </div>
                        </td>
                        <td class="small">{{ $thread->creator?->name ?? '—' }}</td>
                        <td class="small">
                            {{ $thread->participants->take(3)->pluck('name')->implode(', ') }}{{ $thread->participants->count() > 3 ? ' +'.($thread->participants->count() - 3).' more' : '' }}
                        </td>
                        <td class="small">{{ $thread->messages_count }}</td>
                        <td class="small text-nowrap">{{ $thread->last_message_at?->diffForHumans() ?? $thread->created_at?->diffForHumans() }}</td>
                        <td class="text-end">
                            <a href="{{ route('messages.show', $thread) }}" class="btn btn-sm btn-outline-secondary">View</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-chat-dots" aria-hidden="true"></i>No conversations match this search.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($threads->hasPages())
        <div class="card-body py-2">{{ $threads->links() }}</div>
    @endif
</div>
@endsection
