@extends('layouts.app')

@section('title', 'Attendance register')
@section('header', 'Attendance register')
@section('subtitle', ($session->gradeLevel?->name ?? '').' '.($session->section?->name ?? '').' · '.($session->subject?->name ?? 'General').' · '.($session->date?->format('d M Y') ?? ''))

@section('actions')
    <a href="{{ route('attendance.sessions') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Registers</a>
    @if (! $session->locked_at)
        @can('attendance.lock')
            <form method="POST" action="{{ route('attendance.sessions.lock', $session) }}" data-confirm="Lock this register? Further changes will require an approved correction.">
                @csrf
                <button class="btn btn-sm btn-outline-warning"><i class="bi bi-lock me-1" aria-hidden="true"></i>Lock register</button>
            </form>
        @endcan
    @endif
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $session->present_count }}</div><div class="stat-label">Present / late</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon red"><i class="bi bi-person-x" aria-hidden="true"></i></div><div><div class="stat-value">{{ $session->absent_count }}</div><div class="stat-label">Absent</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card"><div class="stat-icon blue"><i class="bi bi-journal-text" aria-hidden="true"></i></div><div><div class="stat-value">{{ $session->records->count() }}</div><div class="stat-label">Total records</div></div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon {{ $session->locked_at ? 'gray' : 'amber' }}"><i class="bi bi-{{ $session->locked_at ? 'lock' : 'unlock' }}" aria-hidden="true"></i></div>
            <div>
                <div class="stat-value iems-fs-105">{{ $session->locked_at ? 'Locked' : 'Open' }}</div>
                <div class="stat-label">{{ $session->locked_at ? $session->locked_at->format('d M Y H:i') : 'Editable by assigned teacher' }}</div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2">
        <span><i class="bi bi-people me-1" aria-hidden="true"></i> Student records</span>
        <span class="small text-muted">Recorded by {{ $session->teacher?->fullName() ?? 'school staff' }}{{ $session->submitted_at ? ' on '.$session->submitted_at->format('d M Y H:i') : '' }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th scope="col">Student</th><th scope="col">Status</th><th scope="col">Remarks</th><th scope="col">Absence SMS alert</th><th scope="col" class="text-end">Request correction</th></tr>
            </thead>
            <tbody>
                @forelse ($session->records as $record)
                    @php($alert = $alerts[$record->id] ?? null)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $record->student?->fullName() ?? 'Unknown student' }}</div>
                            <small class="text-muted">{{ $record->student?->student_number }}</small>
                        </td>
                        <td>
                            <span class="badge-soft {{ ['present' => 'green', 'absent' => 'red', 'late' => 'amber', 'excused' => 'blue'][$record->status] ?? 'gray' }}">{{ ucfirst($record->status) }}</span>
                        </td>
                        <td class="small">{{ $record->remarks ?: '—' }}</td>
                        <td>
                            @if ($alert)
                                @php($color = ['queued' => 'amber', 'processing' => 'amber', 'submitted' => 'blue', 'accepted' => 'blue', 'delivered' => 'green', 'failed' => 'red', 'cancelled' => 'gray', 'pending_configuration' => 'amber'][$alert->status] ?? 'gray')
                                @can('sms.view')
                                    <a href="{{ route('sms.show', $alert) }}" class="badge-soft {{ $color }} text-decoration-none">{{ ucfirst(str_replace('_', ' ', $alert->status)) }}</a>
                                @else
                                    <span class="badge-soft {{ $color }}">{{ ucfirst(str_replace('_', ' ', $alert->status)) }}</span>
                                @endcan
                                <div class="small text-muted">{{ $alert->recipient_phone }} · {{ $alert->recipient_name }}</div>
                            @elseif ($record->status === 'absent')
                                <span class="badge-soft gray">No alert queued</span>
                                <div class="small text-muted">No verified guardian phone</div>
                            @else
                                <span class="small text-muted">—</span>
                            @endif
                        </td>
                        <td class="text-end">
                            @can('attendance.correct')
                                <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#correct-{{ $record->id }}">Correct</button>
                                <div class="modal fade text-start" id="correct-{{ $record->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <form method="POST" action="{{ route('attendance.corrections.store', $record) }}" class="modal-content">
                                            @csrf
                                            <div class="modal-header">
                                                <h5 class="modal-title">Request correction · {{ $record->student?->fullName() }}</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <p class="small text-muted mb-3">Current status: <strong>{{ ucfirst($record->status) }}</strong>. Corrections are reviewed by an attendance approver.</p>
                                                <div class="mb-3">
                                                    <label class="form-label">New status</label>
                                                    <select name="new_status" class="form-select" required aria-label="New status">
                                                        @foreach (\App\Models\AttendanceRecord::STATUSES as $status)
                                                            <option value="{{ $status }}" @selected($status !== $record->status)>{{ ucfirst($status) }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="form-label">Reason *</label>
                                                    <textarea name="reason" rows="3" class="form-control" required maxlength="500" aria-label="Reason"></textarea>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button class="btn btn-sm btn-primary">Submit request</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty-state"><i class="bi bi-people" aria-hidden="true"></i>No attendance records in this register.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
