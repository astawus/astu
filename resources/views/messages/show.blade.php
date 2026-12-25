@extends('layouts.app')

@section('title', $thread->subject)
@section('header', $thread->subject)
@section('subtitle', 'Started '.$thread->created_at?->format('d M Y H:i').' · '.$thread->participants->count().' participant(s)')

@section('actions')
    <a href="{{ route('messages.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Inbox</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-chat-left-text me-1" aria-hidden="true"></i> Conversation</div>
            <div class="card-body d-grid gap-3 iems-scroll-520">
                @forelse ($thread->messages as $message)
                    @php($mine = $message->sender_id === auth()->id())
                    <div class="d-flex {{ $mine ? 'justify-content-end' : '' }}">
                        <div class="border rounded p-3 {{ $mine ? 'bg-primary bg-opacity-10' : 'bg-light' }} iems-maxw-85pct">
                            <div class="d-flex justify-content-between gap-3 small text-muted mb-1">
                                <span class="fw-semibold">{{ $message->sender?->name ?? 'System' }}</span>
                                <span class="text-nowrap">{{ $message->created_at?->format('d M Y H:i') }}</span>
                            </div>
                            <div class="small iems-pre-line">{{ $message->body }}</div>
                        </div>
                    </div>
                @empty
                    <div class="empty-state"><i class="bi bi-chat" aria-hidden="true"></i>No messages in this conversation yet.</div>
                @endforelse
            </div>
        </div>

        @if ($canReply)
            <div class="card">
                <div class="card-header"><i class="bi bi-reply me-1" aria-hidden="true"></i> Reply</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('messages.reply', $thread) }}">
                        @csrf
                        <textarea name="body" rows="4" class="form-control form-control-sm" required maxlength="5000" placeholder="Write your reply…" aria-label="Reply message">{{ old('body') }}</textarea>
                        <div class="d-flex justify-content-end mt-2">
                            <button class="btn btn-sm btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Send reply</button>
                        </div>
                    </form>
                </div>
            </div>
        @else
            <div class="alert alert-info small">
                <i class="bi bi-shield-check me-1" aria-hidden="true"></i>Oversight view is read-only. Only conversation participants can reply to this thread.
            </div>
        @endif
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-people me-1" aria-hidden="true"></i> Participants</span>
                @if ($canModerate)
                    <span class="badge-soft purple">Oversight</span>
                @endif
            </div>
            <div class="list-group list-group-flush">
                @foreach ($thread->participants as $participant)
                    <div class="list-group-item">
                        <div class="fw-semibold small">{{ $participant->name }}</div>
                        <div class="small text-muted">{{ $participant->roles->pluck('name')->implode(', ') ?: 'No role' }}</div>
                        @if ($participant->school)
                            <div class="small text-muted">{{ $participant->school->name }}</div>
                        @endif
                    </div>
                @endforeach
            </div>
            <div class="card-body small text-muted border-top">
                Messages are not sent by SMS or email. Replies are delivered inside the platform only.
            </div>
        </div>
    </div>
</div>
@endsection
