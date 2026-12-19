@extends('layouts.app')

@section('title', 'SMS campaigns')
@section('header', 'SMS campaigns')
@section('subtitle', 'Compose bulk SMS campaigns by audience, preview recipients, and track per-recipient delivery status honestly.')

@section('actions')
    @can('sms.campaigns')
        <a href="{{ route('sms.campaigns.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New campaign</a>
    @endcan
    <a href="{{ route('sms.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Outbox</a>
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Campaigns</div><div class="fs-4 fw-bold">{{ $stats['total'] }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Drafts / scheduled</div><div class="fs-4 fw-bold text-muted">{{ $stats['drafts'] }} <span class="fs-6 fw-normal">/ {{ $stats['scheduled'] }}</span></div></div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Queued / processing</div><div class="fs-4 fw-bold text-warning">{{ $stats['active'] }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Dispatched</div><div class="fs-4 fw-bold text-primary">{{ $stats['dispatched'] }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Campaign messages</div><div class="fs-4 fw-bold">{{ $stats['messages'] }}</div></div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body py-3"><div class="stat-label">Delivered</div><div class="fs-4 fw-bold text-success">{{ $stats['delivered'] }}</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Search</label>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Campaign name or message" aria-label="Search">
            </div>
            <div class="col-md-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">Any status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Audience</label>
                <select name="audience" class="form-select form-select-sm" aria-label="Audience">
                    <option value="">Any audience</option>
                    @foreach ($audiences as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['audience'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
            <div class="col-md-1"><a href="{{ route('sms.campaigns.index') }}" class="btn btn-sm btn-outline-secondary w-100">Reset</a></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-megaphone me-1" aria-hidden="true"></i> Campaign history</span>
        <span class="badge-soft blue">{{ $campaigns->total() }} campaign(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th scope="col">Campaign</th><th scope="col">Audience</th><th scope="col">Status</th><th scope="col">Recipients</th><th scope="col">Delivery breakdown</th><th scope="col">Created</th><th scope="col" class="text-end"></th></tr>
            </thead>
            <tbody>
                @forelse ($campaigns as $campaign)
                    @php($color = ['draft' => 'gray', 'scheduled' => 'blue', 'queued' => 'amber', 'processing' => 'amber', 'dispatched' => 'green', 'failed' => 'red'][$campaign->status] ?? 'gray')
                    <tr>
                        <td class="iems-maxw-300">
                            <div class="fw-semibold"><a href="{{ route('sms.campaigns.show', $campaign) }}" class="text-decoration-none">{{ $campaign->name }}</a></div>
                            <small class="text-muted">{{ \Illuminate\Support\Str::limit($campaign->body, 90) }}</small>
                        </td>
                        <td><span class="badge-soft gray">{{ $audiences[$campaign->audience] ?? ucfirst($campaign->audience) }}</span></td>
                        <td><span class="badge-soft {{ $color }}">{{ ucfirst($campaign->status) }}</span></td>
                        <td class="small">{{ $campaign->recipient_count }}</td>
                        <td class="small">
                            @if (in_array($campaign->status, ['draft', 'scheduled'], true) && ($campaign->delivered_count + $campaign->accepted_count + $campaign->pending_count + $campaign->failed_count + $campaign->cancelled_count) === 0)
                                <span class="text-muted">{{ $campaign->isScheduled() ? 'Scheduled '.$campaign->scheduled_at?->format('d M H:i').' UTC' : 'Not dispatched' }}</span>
                            @else
                                <span class="badge-soft green" title="Delivered">D {{ $campaign->delivered_count }}</span>
                                <span class="badge-soft blue" title="Accepted or sandbox accepted">A {{ $campaign->accepted_count }}</span>
                                <span class="badge-soft amber" title="Queued, processing or pending configuration">P {{ $campaign->pending_count }}</span>
                                <span class="badge-soft red" title="Failed">F {{ $campaign->failed_count }}</span>
                                @if ($campaign->cancelled_count > 0)
                                    <span class="badge-soft gray" title="Cancelled">C {{ $campaign->cancelled_count }}</span>
                                @endif
                            @endif
                        </td>
                        <td class="small text-muted">
                            {{ $campaign->creator?->name ?? 'System' }}<br>
                            {{ $campaign->created_at?->format('d M Y H:i') }}
                        </td>
                        <td class="text-end"><a href="{{ route('sms.campaigns.show', $campaign) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-megaphone" aria-hidden="true"></i>No SMS campaigns yet. Use “New campaign” to compose a bulk SMS by audience and review the recipient preview before sending.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($campaigns->hasPages())
        <div class="card-body py-2">{{ $campaigns->links() }}</div>
    @endif
</div>

<p class="small text-muted mt-3 mb-0">
    Delivery breakdown abbreviations: D = delivered (valid signed callback received), A = accepted / sandbox accepted (gateway or sandbox acknowledged), P = queued, processing or pending configuration, F = failed, C = cancelled. A dispatched campaign does not imply delivery — see each campaign for per-recipient statuses.
</p>
@endsection
