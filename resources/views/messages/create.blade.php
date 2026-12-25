@extends('layouts.app')

@section('title', 'New message')
@section('header', 'New message')
@section('subtitle', 'Start a conversation with one or more members of your school community.')

@section('actions')
    <a href="{{ route('messages.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Inbox</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Compose</div>
            <div class="card-body">
                <form method="POST" action="{{ route('messages.store') }}" class="row g-3">
                    @csrf
                    <div class="col-12">
                        <label class="form-label">Subject *</label>
                        <input name="subject" value="{{ old('subject') }}" class="form-control form-control-sm" required maxlength="150" aria-label="Subject">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Recipients *</label>
                        <div class="border rounded p-2 iems-scroll-280">
                            @forelse ($recipients as $recipient)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="recipients[]" value="{{ $recipient->id }}" id="recipient-{{ $recipient->id }}" @checked(in_array($recipient->id, old('recipients', $selectedRecipientIds ?? [])))>
                                    <label class="form-check-label small" for="recipient-{{ $recipient->id }}">
                                        <span class="fw-semibold">{{ $recipient->name }}</span>
                                        <span class="text-muted">{{ $recipient->roles->pluck('name')->implode(', ') ?: 'No role' }}</span>
                                    </label>
                                </div>
                            @empty
                                <div class="small text-muted">No other active users in this school.</div>
                            @endforelse
                        </div>
                        <div class="form-text">
                            Only authorized users in the active school are listed: students can contact assigned teachers and instructors, teachers can contact colleagues plus their authorized students and guardians, parents can contact their children's teachers and school administration, and principals/administrators have school-wide oversight.
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Message *</label>
                        <textarea name="body" rows="8" class="form-control form-control-sm" required maxlength="5000" aria-label="Message">{{ old('body') }}</textarea>
                    </div>
                    <div class="col-12 d-flex justify-content-end gap-2">
                        <a href="{{ route('messages.index') }}" class="btn btn-sm btn-outline-secondary">Cancel</a>
                        <button class="btn btn-sm btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Send message</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><i class="bi bi-info-circle me-1" aria-hidden="true"></i> How messaging works</div>
            <div class="card-body small text-muted">
                <p>Messages are stored inside the platform and are visible only to the selected participants (and platform oversight roles).</p>
                <p class="mb-0">Messaging does not send SMS or email. For SMS absence alerts see the notification log; for email contact the school office.</p>
            </div>
        </div>
    </div>
</div>
@endsection
