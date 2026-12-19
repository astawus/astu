@extends('layouts.app')

@section('title', 'Notifications')
@section('header', 'Notifications')
@section('subtitle', 'In-app updates for absences, announcements and finance decisions. In-app notifications live only in this inbox and are never an external delivery claim.')

@section('actions')
    @if ($unreadCount > 0)
        <form method="POST" action="{{ route('notifications.read-all') }}">
            @csrf
            <button class="btn btn-sm btn-outline-primary"><i class="bi bi-check2-all me-1" aria-hidden="true"></i>Mark all as read</button>
        </form>
    @endif
@endsection

@section('content')
@php
    $categoryStyles = [
        'attendance' => ['bi-calendar-x', 'amber'],
        'announcement' => ['bi-megaphone', 'blue'],
        'finance' => ['bi-cash-coin', 'green'],
        'general' => ['bi-bell', 'gray'],
    ];
@endphp

<div class="card mb-4">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="btn-group btn-group-sm" role="group" aria-label="Notification filters">
            <a href="{{ route('notifications.index') }}" class="btn {{ $filter === 'all' ? 'btn-primary' : 'btn-outline-secondary' }}">All ({{ $totalCount }})</a>
            <a href="{{ route('notifications.index', ['filter' => 'unread']) }}" class="btn {{ $filter === 'unread' ? 'btn-primary' : 'btn-outline-secondary' }}">Unread ({{ $unreadCount }})</a>
        </div>
        <div class="small text-muted">Showing {{ $notifications->count() }} of {{ $notifications->total() }} notification(s)</div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-bell me-1" aria-hidden="true"></i> {{ $filter === 'unread' ? 'Unread notifications' : 'All notifications' }}</span>
        <span class="badge-soft {{ $unreadCount > 0 ? 'amber' : 'gray' }}">{{ $unreadCount }} unread</span>
    </div>
    <div class="list-group list-group-flush">
        @forelse ($notifications as $notification)
            @php($data = is_array($notification->data) ? $notification->data : [])
            @php($category = (string) ($data['category'] ?? 'general'))
            @php($style = $categoryStyles[$category] ?? $categoryStyles['general'])
            @php($url = $data['url'] ?? null)
            <div class="list-group-item {{ $notification->read_at ? '' : 'bg-light' }}">
                <div class="d-flex gap-3">
                    <div class="stat-icon {{ $style[1] }} flex-shrink-0"><i class="bi {{ $style[0] }}" aria-hidden="true"></i></div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="fw-semibold">{{ $data['title'] ?? 'Notification' }}</span>
                            @if ($notification->read_at === null)
                                <span class="badge text-bg-primary">Unread</span>
                            @endif
                            <span class="badge-soft gray text-capitalize">{{ $category }}</span>
                        </div>
                        <div class="small mt-1 iems-pre-line">{{ \Illuminate\Support\Str::limit((string) ($data['body'] ?? ''), 500) }}</div>
                        <div class="small text-muted mt-1">{{ $notification->created_at?->format('d M Y H:i') }} · {{ $notification->created_at?->diffForHumans() }}</div>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            @if (is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//'))
                                <a href="{{ route('notifications.open', $notification->id) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Open</a>
                            @endif
                            @if ($notification->read_at === null)
                                <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Mark read</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="list-group-item">
                <div class="empty-state">
                    <i class="bi bi-bell-slash" aria-hidden="true"></i>
                    {{ $filter === 'unread' ? 'You have no unread notifications.' : 'No notifications yet.' }}
                </div>
            </div>
        @endforelse
    </div>
    @if ($notifications->hasPages())
        <div class="card-body py-2">{{ $notifications->links() }}</div>
    @endif
</div>
@endsection
