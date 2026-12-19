@extends('layouts.app')

@section('title', 'SMS message #'.$message->id)
@section('header', 'SMS message #'.$message->id)
@section('subtitle', 'To '.($message->recipient_name ?: 'recipient').' | '.$message->recipient_phone)

@section('actions')
    <a href="{{ route('sms.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Outbox</a>
    @can('sms.retry')
        @if (! in_array($message->status, ['delivered', 'accepted', 'sandbox_accepted', 'cancelled'], true))
            <form method="POST" action="{{ route('sms.retry', $message) }}">@csrf<button class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Retry</button></form>
        @endif
        @if (! in_array($message->status, ['delivered', 'accepted', 'sandbox_accepted'], true) && $message->status !== 'cancelled')
            <form method="POST" action="{{ route('sms.cancel', $message) }}" data-confirm="Cancel this message?">@csrf<button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button></form>
        @endif
    @endcan
@endsection

@section('content')
@php($color = ['queued' => 'amber', 'processing' => 'amber', 'submitted' => 'blue', 'accepted' => 'blue', 'sandbox_accepted' => 'blue', 'delivered' => 'green', 'failed' => 'red', 'cancelled' => 'gray', 'pending_configuration' => 'amber'][$message->status] ?? 'gray')
<div class="row g-4">
    <div class="col-lg-7">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-envelope me-1" aria-hidden="true"></i> Message</span>
                <span class="badge-soft {{ $color }}">{{ ucfirst(str_replace('_', ' ', $message->status)) }}</span>
            </div>
            <div class="card-body">
                <div class="p-3 rounded border bg-light mb-3 iems-pre-wrap">{{ $message->body }}</div>
                @if ($message->last_error)
                    <div class="alert alert-warning small mb-0">
                        <strong>Last error:</strong> {{ $message->last_error }}
                    </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-clock-history me-1" aria-hidden="true"></i> Gateway attempts</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Time</th><th scope="col">Provider</th><th scope="col">Status</th><th scope="col">Response / error</th></tr></thead>
                    <tbody>
                        @forelse ($message->smsLogs as $log)
                            <tr>
                                <td class="small text-muted">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                                <td class="small">{{ $log->provider ?? '—' }}</td>
                                <td>
                                    <span class="badge-soft {{ in_array($log->status, ['accepted', 'sandbox_accepted', 'delivered'], true) ? 'green' : ($log->status === 'failed' ? 'red' : 'amber') }}">{{ ucfirst(str_replace('_', ' ', $log->status ?? '—')) }}</span>
                                </td>
                                <td class="small iems-maxw-320">{{ \Illuminate\Support\Str::limit($log->response_body ?? $log->error ?? '—', 200) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted small">No gateway attempts recorded yet. Run the queue worker to process queued messages.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><i class="bi bi-info-circle me-1" aria-hidden="true"></i> Delivery details</div>
            <div class="card-body small">
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Status</span><span class="fw-semibold">{{ ucfirst(str_replace('_', ' ', $message->status)) }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Event</span><span>{{ ucfirst(str_replace('_', ' ', $message->event_type)) }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Channel</span><span>{{ strtoupper($message->channel) }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Recipient</span><span>{{ $message->recipient_name ?: '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Phone</span><span>{{ $message->recipient_phone }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Provider</span><span>{{ $message->provider ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Provider message ID</span><span>{{ $message->provider_message_id ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Attempts</span><span>{{ $message->attempts }} / {{ $message->max_attempts }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Scheduled for</span><span>{{ $message->available_at?->format('d M Y H:i') ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Submitted</span><span>{{ $message->submitted_at?->format('d M Y H:i') ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Delivered</span><span>{{ $message->delivered_at?->format('d M Y H:i') ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Created</span><span>{{ $message->created_at?->format('d M Y H:i') }}</span></div>
                <hr>
                <div class="text-muted"><span class="fw-semibold">Idempotency key</span><div class="text-break"><code>{{ $message->idempotency_key }}</code></div></div>
                <p class="text-muted mt-3 mb-0">A message is marked <code>accepted</code> (or <code>sandbox_accepted</code> in sandbox mode) when the gateway or sandbox accepts it, and only marked <code>delivered</code> after a valid signed delivery callback. Failed or late receipts are logged without regressing the status.</p>
            </div>
        </div>
    </div>
</div>
@endsection
