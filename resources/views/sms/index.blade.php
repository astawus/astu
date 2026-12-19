@extends('layouts.app')

@section('title', 'SMS notifications')
@section('header', 'SMS notifications')
@section('subtitle', 'Outbox of queued, sent and failed messages. Statuses reflect real gateway responses only.')

@section('actions')
    <a href="{{ route('sms.campaigns.index') }}" class="btn btn-sm btn-primary"><i class="bi bi-megaphone me-1" aria-hidden="true"></i>SMS campaigns</a>
    @can('integrations.manage')
        <a href="{{ route('settings.index') }}#integrations" class="btn btn-sm btn-outline-secondary"><i class="bi bi-sliders me-1" aria-hidden="true"></i>SMS settings</a>
    @endcan
@endsection

@section('content')
@unless ($providerConfigured)
    <div class="alert alert-warning">
        <div class="d-flex gap-2">
            <i class="bi bi-exclamation-triangle fs-5" aria-hidden="true"></i>
            <div>
                <strong>No live or sandbox SMS gateway is configured.</strong>
                <div class="small">{{ $providerReason ?: 'Enable a provider with live credentials or sandbox mode in Settings to send SMS.' }}</div>
                <div class="small mt-1">Messages will be stored with status <code>pending_configuration</code> — they are never marked delivered without a gateway response. Ensure <code>php artisan queue:work</code> is running.</div>
            </div>
        </div>
    </div>
@endunless

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-3"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Queued</div><div class="fs-4 fw-bold">{{ $stats['queued'] }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-3"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Pending config</div><div class="fs-4 fw-bold text-warning">{{ $stats['pending_configuration'] }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-3"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Accepted</div><div class="fs-4 fw-bold text-primary">{{ $stats['accepted'] }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-3"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Sandbox accepted</div><div class="fs-4 fw-bold text-info">{{ $stats['sandbox_accepted'] }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-3"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Delivered</div><div class="fs-4 fw-bold text-success">{{ $stats['delivered'] }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-3"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Failed</div><div class="fs-4 fw-bold text-danger">{{ $stats['failed'] }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-3"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Cancelled</div><div class="fs-4 fw-bold text-muted">{{ $stats['cancelled'] }}</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Search</label>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Recipient, phone or message" aria-label="Search">
            </div>
            <div class="col-md-2">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">Any status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Event</label>
                <select name="event" class="form-select form-select-sm" aria-label="Event">
                    <option value="">Any event</option>
                    @foreach (['attendance.absence' => 'Attendance absence', 'sms.campaign' => 'Campaign', 'sms.test' => 'Test message', 'sms.sandbox_bulk' => 'Sandbox bulk'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['event'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
            <div class="col-md-2"><a href="{{ route('sms.index') }}" class="btn btn-sm btn-outline-secondary w-100">Reset</a></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-chat-dots me-1" aria-hidden="true"></i> Outbox</span>
        <span class="badge-soft blue">{{ $messages->total() }} message(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th scope="col">Recipient</th><th scope="col">Message</th><th scope="col">Event</th><th scope="col">Status</th><th scope="col">Attempts</th><th scope="col">Created</th><th scope="col" class="text-end"></th></tr>
            </thead>
            <tbody>
                @forelse ($messages as $message)
                    @php($color = ['queued' => 'amber', 'processing' => 'amber', 'submitted' => 'blue', 'accepted' => 'blue', 'sandbox_accepted' => 'blue', 'delivered' => 'green', 'failed' => 'red', 'cancelled' => 'gray', 'pending_configuration' => 'amber'][$message->status] ?? 'gray')
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $message->recipient_name ?: '—' }}</div>
                            <small class="text-muted">{{ $message->recipient_phone }}</small>
                        </td>
                        <td class="small iems-maxw-340">{{ \Illuminate\Support\Str::limit($message->body, 110) }}</td>
                        <td><span class="badge-soft gray">{{ ucfirst(str_replace('_', ' ', $message->event_type)) }}</span></td>
                        <td><span class="badge-soft {{ $color }}">{{ ucfirst(str_replace('_', ' ', $message->status)) }}</span></td>
                        <td class="small">{{ $message->attempts }} / {{ $message->max_attempts }}</td>
                        <td class="small text-muted">{{ $message->created_at?->format('d M Y H:i') }}</td>
                        <td class="text-end"><a href="{{ route('sms.show', $message) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-chat-dots" aria-hidden="true"></i>No SMS messages recorded yet. Absence alerts appear here when attendance is submitted.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($messages->hasPages())
        <div class="card-body py-2">{{ $messages->links() }}</div>
    @endif
</div>
@endsection
