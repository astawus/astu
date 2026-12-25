@extends('layouts.app')

@section('title', 'Teachers · '.$student->fullName())
@section('header', $student->fullName().' — teachers and school contacts')
@section('subtitle', 'Teachers linked to this child through the class, subject assignments and enrolled courses, plus school office contacts.')

@section('actions')
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('messages.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Messages</a>
@endsection

@section('content')
@include('portal.parent._nav', ['student' => $student])

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-person-workspace me-1" aria-hidden="true"></i> Teachers for this child</span>
                <span class="badge-soft blue">{{ $entries->count() }}</span>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($entries as $entry)
                    <div class="list-group-item d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <div class="fw-semibold">{{ $entry['name'] }}</div>
                            <div class="small text-muted">{{ implode(' · ', $entry['roles']) }}</div>
                            @if ($entry['details'] !== [])
                                <div class="small text-muted">{{ implode(', ', $entry['details']) }}</div>
                            @endif
                            @if ($entry['teacher']->email)
                                <div class="small"><i class="bi bi-envelope me-1" aria-hidden="true"></i>{{ $entry['teacher']->email }}</div>
                            @endif
                        </div>
                        @if ($entry['can_message'] && $entry['user_id'])
                            @can('messages.use')
                                <a href="{{ route('messages.create', ['to' => $entry['user_id']]) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Message</a>
                            @endcan
                        @else
                            <span class="small text-muted">No messaging account</span>
                        @endif
                    </div>
                @empty
                    <div class="list-group-item">
                        <div class="empty-state"><i class="bi bi-person-workspace" aria-hidden="true"></i>No teachers are linked to this child yet. Contact the school office if this is unexpected.</div>
                    </div>
                @endforelse
            </div>
            <div class="card-body small text-muted border-top">Teacher details are limited to staff members linked to the child's active class, subject assignments or enrolled courses. In-platform messages can only be sent to authorized recipients.</div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-building me-1" aria-hidden="true"></i> School contact</div>
            <div class="card-body small">
                <div class="fw-semibold mb-2">{{ $student->school?->name ?? 'School' }}</div>
                @if ($student->school?->principal_name)
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Principal</span><span>{{ $student->school->principal_name }}</span></div>
                @endif
                @if ($student->school?->address)
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Address</span><span class="text-end">{{ $student->school->address }}{{ $student->school->city ? ', '.$student->school->city : '' }}</span></div>
                @endif
                @if ($student->school?->telephone)
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Telephone</span><span>{{ $student->school->telephone }}</span></div>
                @endif
                @if ($student->school?->official_email)
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Email</span><span>{{ $student->school->official_email }}</span></div>
                @endif
                @if ($student->school?->website)
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Website</span><span>{{ $student->school->website }}</span></div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-envelope-paper me-1" aria-hidden="true"></i> School office messaging</span>
                <span class="badge-soft blue">{{ $officeRecipients->count() }}</span>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($officeRecipients as $recipient)
                    <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                        <div>
                            <div class="fw-semibold small">{{ $recipient->name }}</div>
                            <div class="small text-muted">{{ $recipient->roles->pluck('name')->implode(', ') ?: 'School staff' }}</div>
                        </div>
                        @can('messages.use')
                            <a href="{{ route('messages.create', ['to' => $recipient->id]) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Message</a>
                        @endcan
                    </div>
                @empty
                    <div class="list-group-item small text-muted">No school office messaging contacts are available.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
