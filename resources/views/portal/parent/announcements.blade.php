@extends('layouts.app')

@section('title', 'Announcements · '.$student->fullName())
@section('header', $student->fullName().' — school announcements')
@section('subtitle', 'Published announcements addressed to parents, everyone or the public.')

@section('actions')
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('messages.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Messages</a>
@endsection

@section('content')
@include('portal.parent._nav', ['student' => $student])

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-megaphone me-1" aria-hidden="true"></i> Announcements</span>
        <span class="badge-soft blue">{{ $announcements->total() }}</span>
    </div>
    <div class="list-group list-group-flush">
        @forelse ($announcements as $announcement)
            <article class="list-group-item">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <h2 class="h6 mb-1">{{ $announcement->title }}</h2>
                    <span class="badge-soft {{ $announcement->audience === 'parents' ? 'purple' : ($announcement->audience === 'public' ? 'green' : 'blue') }}">
                        {{ ['all' => 'Everyone', 'parents' => 'Parents', 'public' => 'Public'][$announcement->audience] ?? ucfirst($announcement->audience) }}
                    </span>
                </div>
                <div class="small text-muted mb-2">
                    <i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ ($announcement->publish_at ?? $announcement->created_at)?->format('d M Y H:i') ?? '—' }}
                    @if ($announcement->expires_at)
                        · <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Visible until {{ $announcement->expires_at->format('d M Y') }}
                    @endif
                </div>
                <div class="small">{!! nl2br(e($announcement->body)) !!}</div>
            </article>
        @empty
            <div class="list-group-item">
                <div class="empty-state"><i class="bi bi-megaphone" aria-hidden="true"></i>No current announcements for parents from this school.</div>
            </div>
        @endforelse
    </div>
    @if ($announcements->hasPages())
        <div class="card-body py-2">{{ $announcements->links() }}</div>
    @endif
    <div class="card-body small text-muted border-top">Only published and unexpired announcements addressed to parents, everyone or the public are shown. Staff-only drafts are not visible in the parent portal.</div>
</div>
@endsection
