@extends('layouts.app')

@section('title', 'SMS history · '.$student->fullName())
@section('header', $student->fullName().' — SMS notification history')
@section('subtitle', 'SMS messages addressed to your guardian phone about this child and parent-level school broadcasts.')

@section('actions')
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('portal.parent.attendance', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Attendance</a>
@endsection

@section('content')
@include('portal.parent._nav', ['student' => $student])

@if (! $guardian->isVerified())
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Your phone number is not verified, so SMS absence alerts cannot be sent. Ask the school registrar to verify your phone number.</div>
@endif

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-chat-left-text me-1" aria-hidden="true"></i> SMS history</span>
        <span class="badge-soft blue">{{ $messages->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Recorded</th>
                    <th scope="col">Type</th>
                    <th scope="col">Recipient phone</th>
                    <th scope="col">Message</th>
                    <th scope="col">Status</th>
                    <th scope="col">Provider</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($messages as $message)
                    @php($statusColor = match ($message->status) {
                        \App\Models\NotificationOutbox::STATUS_DELIVERED => 'green',
                        \App\Models\NotificationOutbox::STATUS_FAILED => 'red',
                        \App\Models\NotificationOutbox::STATUS_CANCELLED => 'gray',
                        \App\Models\NotificationOutbox::STATUS_PENDING_CONFIGURATION => 'amber',
                        default => 'blue',
                    })
                    <tr>
                        <td class="small text-nowrap">{{ $message->created_at?->format('d M Y H:i') ?? '—' }}</td>
                        <td class="small">
                            {{ $message->event_type === 'attendance.absence' ? 'Attendance absence alert' : ($message->event_type === 'sms.campaign' ? 'School SMS broadcast' : ucfirst(str_replace(['.', '_'], ' ', (string) $message->event_type))) }}
                        </td>
                        <td class="small">{{ $message->recipient_phone ?? '—' }}</td>
                        <td class="small">{{ \Illuminate\Support\Str::limit($message->body, 140) }}</td>
                        <td><span class="badge-soft {{ $statusColor }}">{{ \App\Services\ParentPortalService::notificationStatusLabel((string) $message->status) }}</span></td>
                        <td class="small">{{ $message->provider ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-chat-left-text" aria-hidden="true"></i>No SMS messages have been recorded for this child or your guardian phone yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($messages->hasPages())
        <div class="card-body py-2">{{ $messages->links() }}</div>
    @endif
    <div class="card-body small text-muted border-top">
        Statuses reflect the SMS gateway workflow. Delivered means the provider confirmed delivery; queued, submitted, accepted, pending configuration and sandbox statuses do not confirm delivery to a real handset.
    </div>
</div>
@endsection
