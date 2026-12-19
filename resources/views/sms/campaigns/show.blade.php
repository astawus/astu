@extends('layouts.app')

@section('title', 'SMS campaign · '.$campaign->name)
@section('header', $campaign->name)
@section('subtitle', 'SMS campaign #'.$campaign->id.' · '.($audiences[$campaign->audience] ?? ucfirst($campaign->audience)).' · created by '.($campaign->creator?->name ?? 'System'))

@section('actions')
    <a href="{{ route('sms.campaigns.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Campaign history</a>
    <a href="{{ route('sms.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Outbox</a>
    @can('sms.campaigns')
        @if ($campaign->isDraft() || $campaign->isScheduled())
            <form method="POST" action="{{ route('sms.campaigns.dispatch', $campaign) }}" data-confirm="{{ $campaign->isScheduled() ? 'Dispatch this scheduled campaign now?' : 'Dispatch this draft campaign now?' }} Recipients are resolved from the saved audience filters.">
                @csrf
                <button class="btn btn-sm btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>{{ $campaign->isScheduled() ? 'Dispatch now' : 'Dispatch draft' }}</button>
            </form>
        @endif
    @endcan
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

@php
    $campaignColor = ['draft' => 'gray', 'scheduled' => 'blue', 'queued' => 'amber', 'processing' => 'amber', 'dispatched' => 'green', 'failed' => 'red'][$campaign->status] ?? 'gray';
    $delivered = (int) ($statusCounts['delivered'] ?? 0);
    $accepted = (int) (($statusCounts['accepted'] ?? 0) + ($statusCounts['sandbox_accepted'] ?? 0));
    $sandboxAccepted = (int) ($statusCounts['sandbox_accepted'] ?? 0);
    $pending = (int) (($statusCounts['queued'] ?? 0) + ($statusCounts['processing'] ?? 0) + ($statusCounts['pending_configuration'] ?? 0));
    $failed = (int) ($statusCounts['failed'] ?? 0);
    $cancelled = (int) ($statusCounts['cancelled'] ?? 0);
@endphp

@if ($campaign->status === 'draft')
    <div class="alert alert-info">
        <i class="bi bi-pencil me-1" aria-hidden="true"></i>
        <strong>Draft campaign.</strong> No messages have been queued. Dispatch uses the saved audience filters to resolve recipients now and creates one outbox message per unique phone number.
    </div>
@elseif ($campaign->isScheduled())
    <div class="alert alert-info">
        <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>
        <strong>Scheduled campaign.</strong> Planned for {{ $campaign->scheduled_at?->format('d M Y H:i') }} UTC. No messages have been queued yet. The scheduler queues it when due (<code>php artisan sms:dispatch-scheduled</code>, every minute), subject to the school's campaign switch and limits. You can dispatch it now or cancel the schedule below.
    </div>
@elseif (in_array($campaign->status, ['queued', 'processing'], true))
    <div class="alert alert-warning">
        <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>
        <strong>Campaign queued.</strong> Ensure <code>php artisan queue:work</code> is running to process the batch through the SMS gateway or sandbox driver.
    </div>
@elseif ($campaign->status === 'failed')
    <div class="alert alert-danger">
        <i class="bi bi-x-octagon me-1" aria-hidden="true"></i>
        <strong>Campaign job failed.</strong> Review the recipient statuses and errors below.
        @if ($campaign->failure_reason)
            <div class="small mt-1">{{ $campaign->failure_reason }}</div>
        @endif
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Recipients</div><div class="fs-4 fw-bold">{{ $campaign->recipient_count }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Delivered</div><div class="fs-4 fw-bold text-success">{{ $delivered }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Accepted / sandbox</div><div class="fs-4 fw-bold text-primary">{{ $accepted }}</div><div class="small text-muted">{{ $sandboxAccepted }} sandbox</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Queued / pending config</div><div class="fs-4 fw-bold text-warning">{{ $pending }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Failed</div><div class="fs-4 fw-bold text-danger">{{ $failed }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Cancelled</div><div class="fs-4 fw-bold text-muted">{{ $cancelled }}</div></div></div></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-envelope me-1" aria-hidden="true"></i> Message</span>
                <span class="badge-soft {{ $campaignColor }}">{{ ucfirst($campaign->status) }}</span>
            </div>
            <div class="card-body">
                <div class="p-3 rounded border bg-light mb-3 iems-pre-wrap">{{ $campaign->body }}</div>
                <div class="small text-muted">
                    {{ $analysis['characters'] }} characters · {{ $analysis['encoding'] }} · {{ $analysis['segments'] }} segment(s) · {{ $analysis['remaining'] }} remaining in last segment
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-info-circle me-1" aria-hidden="true"></i> Campaign details</div>
            <div class="card-body small">
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Status</span><span class="fw-semibold">{{ ucfirst($campaign->status) }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Audience</span><span>{{ $audiences[$campaign->audience] ?? ucfirst($campaign->audience) }}</span></div>
                @if ($grade)
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Grade filter</span><span>{{ $grade->name }}</span></div>
                @endif
                @if ($section)
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Section filter</span><span>{{ $section->gradeLevel?->name }} — {{ $section->name }}</span></div>
                @endif
                @if ($campaign->audience === 'parents')
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Guardian scope</span><span>{{ ($filters['guardian_scope'] ?? 'primary') === 'primary' ? 'Primary guardians only' : 'All linked guardians' }}</span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Verified phones only</span><span>{{ ($filters['verified_only'] ?? false) ? 'Yes' : 'No' }}</span></div>
                @endif
                @if (in_array($campaign->audience, ['parents', 'students'], true))
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Student status</span><span>{{ ($filters['student_status'] ?? 'active') === 'active' ? 'Active only' : 'All statuses' }}</span></div>
                @endif
                @if (in_array($campaign->audience, ['teachers', 'staff'], true))
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Teacher / staff status</span><span>{{ ($filters['staff_status'] ?? 'active') === 'active' ? 'Active only' : 'All statuses' }}</span></div>
                @endif
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Created by</span><span>{{ $campaign->creator?->name ?? 'System' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Created</span><span>{{ $campaign->created_at?->format('d M Y H:i') }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Scheduled for</span><span>{{ $campaign->scheduled_at ? $campaign->scheduled_at->format('d M Y H:i').' UTC' : '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Dispatched / queued</span><span>{{ $campaign->dispatched_at?->format('d M Y H:i') ?? '—' }}</span></div>
                <hr>
                <p class="text-muted mb-0">A message is <code>accepted</code> or <code>sandbox_accepted</code> when the gateway or sandbox accepts it, and only marked <code>delivered</code> after a valid signed delivery callback. <code>pending_configuration</code> means no live or sandbox SMS provider was available — nothing was sent.</p>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-list-check me-1" aria-hidden="true"></i> Recipient delivery status</span>
        <form method="GET" class="d-flex gap-2 align-items-center">
            <select name="status" class="form-select form-select-sm" data-auto-submit aria-label="Delivery status">
                <option value="">Any status</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected($filterStatus === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                @endforeach
            </select>
            @if ($filterStatus !== '')
                <a href="{{ route('sms.campaigns.show', $campaign) }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            @endif
            <span class="badge-soft blue">{{ $messages->total() }} message(s)</span>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th scope="col">Recipient</th><th scope="col">Details</th><th scope="col">Status</th><th scope="col">Provider</th><th scope="col">Attempts</th><th scope="col">Last update</th><th scope="col" class="text-end"></th></tr>
            </thead>
            <tbody>
                @forelse ($messages as $message)
                    @php($color = ['queued' => 'amber', 'processing' => 'amber', 'submitted' => 'blue', 'accepted' => 'blue', 'sandbox_accepted' => 'blue', 'delivered' => 'green', 'failed' => 'red', 'cancelled' => 'gray', 'pending_configuration' => 'amber'][$message->status] ?? 'gray')
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $message->recipient_name ?: '—' }}</div>
                            <small class="text-muted">{{ $message->recipient_phone }}</small>
                        </td>
                        <td class="small text-muted iems-maxw-280">
                            {{ data_get($message->payload, 'context') ?: ucfirst((string) data_get($message->payload, 'recipient_type', 'recipient')) }}
                        </td>
                        <td>
                            <span class="badge-soft {{ $color }}">{{ ucfirst(str_replace('_', ' ', $message->status)) }}</span>
                            @if ($message->last_error)
                                <div class="small text-danger mt-1 iems-maxw-220">{{ \Illuminate\Support\Str::limit($message->last_error, 120) }}</div>
                            @endif
                        </td>
                        <td class="small">
                            {{ $message->provider ?? '—' }}
                            @if ($message->provider_message_id)
                                <div class="text-muted">{{ $message->provider_message_id }}</div>
                            @endif
                        </td>
                        <td class="small">{{ $message->attempts }} / {{ $message->max_attempts }}</td>
                        <td class="small text-muted">
                            {{ ($message->delivered_at ?? $message->submitted_at ?? $message->updated_at)?->format('d M Y H:i') }}
                            @if ($message->delivered_at)
                                <div class="text-success">Delivered</div>
                            @endif
                        </td>
                        <td class="text-end"><a href="{{ route('sms.show', $message) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7">
                        <div class="empty-state">
                            <i class="bi bi-envelope" aria-hidden="true"></i>
                            @if ($campaign->isDraft() || $campaign->isScheduled())
                                This campaign has not been dispatched yet. Dispatch it to create recipient messages.
                            @else
                                No recipient messages match this status filter.
                            @endif
                        </div>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($messages->hasPages())
        <div class="card-body py-2">{{ $messages->links() }}</div>
    @endif
</div>

@can('sms.campaigns')
    @if ($campaign->isDraft() || $campaign->isScheduled())
        <div class="card mt-4">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="small text-muted">
                    Dispatching resolves the saved filters again, checks the school's campaign switch and limits, queues one outbox message per unique recipient phone, and submits the batch through the provider <code>sendBulk()</code> contract (or the local sandbox driver).
                </div>
                <div class="d-flex gap-2">
                    <form method="POST" action="{{ route('sms.campaigns.destroy', $campaign) }}" data-confirm="{{ $campaign->isScheduled() ? 'Cancel this scheduled campaign?' : 'Delete this draft campaign?' }}">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>{{ $campaign->isScheduled() ? 'Cancel schedule' : 'Delete draft' }}</button>
                    </form>
                    <form method="POST" action="{{ route('sms.campaigns.dispatch', $campaign) }}" data-confirm="{{ $campaign->isScheduled() ? 'Dispatch this scheduled campaign now?' : 'Dispatch this draft campaign now?' }}">
                        @csrf
                        <button class="btn btn-sm btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>{{ $campaign->isScheduled() ? 'Dispatch now' : 'Dispatch draft' }}</button>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endcan
@endsection
