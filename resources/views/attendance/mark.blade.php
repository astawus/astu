@extends('layouts.app')

@section('title', 'Mark attendance')
@section('header', 'Mark attendance')
@section('subtitle', 'Record daily or subject attendance. Absent students with verified guardian phones trigger SMS alerts.')

@section('actions')
    @can('attendance.view')
        <a href="{{ route('attendance.sessions') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-journal-check me-1" aria-hidden="true"></i>Registers</a>
    @endcan
    @can('attendance.reports')
        <a href="{{ route('attendance.reports') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart me-1" aria-hidden="true"></i>Reports</a>
    @endcan
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Section / class *</label>
                <select name="section_id" class="form-select form-select-sm" required aria-label="Section / class">
                    <option value="">Select section…</option>
                    @foreach ($sections as $item)
                        <option value="{{ $item->id }}" @selected($selectedSection == $item->id)>{{ $item->gradeLevel?->name }} {{ $item->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Subject (optional)</label>
                <select name="subject_id" class="form-select form-select-sm" aria-label="Subject (optional)">
                    <option value="">General / daily attendance</option>
                    @foreach ($subjects as $subject)
                        <option value="{{ $subject->id }}" @selected($selectedSubject == $subject->id)>{{ $subject->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Date *</label>
                <input type="date" name="date" value="{{ $date }}" max="{{ today()->toDateString() }}" class="form-control form-control-sm" required aria-label="Date">
            </div>
            <div class="col-md-2">
                <button class="btn btn-sm btn-primary w-100"><i class="bi bi-people me-1" aria-hidden="true"></i>Load roster</button>
            </div>
        </form>
        @if ($teacher)
            <div class="form-text mt-2">Signed in as teacher {{ $teacher->fullName() }}{{ $canMarkAny ? ' (attendance oversight)' : ' — only your assigned sections/subjects are listed' }}.</div>
        @endif
    </div>
</div>

@if ($section && $roster->isEmpty())
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i> No active students are enrolled in {{ $section->gradeLevel?->name }} {{ $section->name }}. Enrol students before marking attendance.</div>
@endif

@if ($section && $roster->isNotEmpty())
    @if ($session?->isLocked())
        <div class="alert alert-info"><i class="bi bi-lock me-1" aria-hidden="true"></i> This register was locked on {{ $session->locked_at?->format('d M Y H:i') }}. Corrections must be requested and approved.</div>
    @else
        <div class="card mb-4">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i> Offline capture and sync</span>
                <span class="badge-soft gray" data-attendance-connection-badge>Online</span>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-2">
                    If this page is already open when the connection drops, save the register and it is queued in this browser on this device, then synced to the server when the connection returns. Registers are never cached by the service worker, and queued entries are not available on other devices.
                </p>
                <p class="small mb-2" data-attendance-connection-status role="status" aria-live="polite"></p>
                <div class="alert alert-warning d-none mb-2" data-attendance-conflict-notice role="alert"></div>
                <ul class="list-group list-group-flush small mb-2" data-attendance-queue-list></ul>
                <p class="small text-muted mb-0" data-attendance-queue-empty>No queued offline entries are stored on this device for this account.</p>
                <div class="small" data-attendance-sync-status role="status" aria-live="polite"></div>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('attendance.store') }}"
        data-attendance-form
        data-bulk-form
        data-bulk-kind="attendance"
        data-sync-url="{{ route('attendance.sync') }}"
        data-session-show-url="{{ route('attendance.sessions.show', ['session' => '__SESSION__']) }}"
        data-queue-scope="{{ $schoolId }}-{{ auth()->id() }}"
        data-locked="{{ $session?->isLocked() ? '1' : '0' }}">
        @csrf
        <input type="hidden" name="section_id" value="{{ $section->id }}">
        <input type="hidden" name="subject_id" value="{{ $selectedSubject ?: '' }}">
        <input type="hidden" name="date" value="{{ $date }}">
        <input type="hidden" name="base_revision" value="{{ $session?->revision ?? 0 }}">
        <input type="hidden" name="base_session_id" value="{{ $session?->id ?? '' }}">

        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span data-attendance-summary><i class="bi bi-journal-check me-1" aria-hidden="true"></i> {{ $section->gradeLevel?->name }} {{ $section->name }} · {{ \Illuminate\Support\Carbon::parse($date)->format('d M Y') }}{{ $selectedSubject ? ' · '.($subjects->firstWhere('id', $selectedSubject)?->name) : ' · General' }}</span>
                <div class="d-flex gap-2 no-print">
                    <button type="button" class="btn btn-sm btn-outline-success" data-mark-all="present">All present</button>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-mark-all="absent">All absent</button>
                </div>
            </div>
            @unless ($session?->isLocked())
                <div class="card-body iems-bulk-toolbar d-flex flex-wrap align-items-end gap-2">
                    <div class="me-auto">
                        <span class="fw-semibold small" data-bulk-count aria-live="polite">0 selected</span>
                        <div class="small text-muted">Set a status or clear remarks for checked students, then save attendance.</div>
                    </div>
                    <div>
                        <label class="form-label small mb-1" for="bulkAttendanceStatus">Status for selected</label>
                        <select id="bulkAttendanceStatus" class="form-select form-select-sm" data-bulk-status-select aria-label="Status for selected students">
                            @foreach ($statusOptions as $status)
                                <option value="{{ $status }}">{{ ucfirst($status) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bulk-action="set-attendance-status" disabled>
                        <i class="bi bi-check2-square me-1" aria-hidden="true"></i>Apply status
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bulk-action="clear-attendance-remarks" disabled>
                        <i class="bi bi-eraser me-1" aria-hidden="true"></i>Clear remarks
                    </button>
                    <div class="small text-muted w-100" data-bulk-status role="status" aria-live="polite"></div>
                </div>
            @endunless
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            @unless ($session?->isLocked())
                                <th scope="col"><span class="visually-hidden">Select</span><input type="checkbox" class="form-check-input" data-bulk-select-all aria-label="Select all students"></th>
                            @endunless
                            <th scope="col" class="iems-w-34pct">Student</th><th scope="col">Status</th><th scope="col" class="iems-w-28pct">Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($roster as $enrollment)
                            @php($student = $enrollment->student)
                            @php($current = old('statuses.'.$student->id, $statuses[$student->id] ?? 'present'))
                            <tr>
                                @unless ($session?->isLocked())
                                    <td><input type="checkbox" class="form-check-input" data-bulk-select value="{{ $student->id }}" aria-label="Select {{ $student->fullName() }}"></td>
                                @endunless
                                <td>
                                    <div class="fw-semibold">{{ $student->fullName() }}</div>
                                    <small class="text-muted">{{ $student->student_number }}</small>
                                </td>
                                <td>
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Status for {{ $student->fullName() }}">
                                        @foreach ($statusOptions as $status)
                                            <input type="radio" class="btn-check" name="statuses[{{ $student->id }}]" id="st-{{ $student->id }}-{{ $status }}" value="{{ $status }}" @checked($current === $status) @disabled($session?->isLocked()) required>
                                            <label class="btn btn-outline-{{ ['present' => 'success', 'absent' => 'danger', 'late' => 'warning', 'excused' => 'info'][$status] ?? 'secondary' }}" for="st-{{ $student->id }}-{{ $status }}">{{ ucfirst($status) }}</label>
                                        @endforeach
                                    </div>
                                </td>
                                <td>
                                    <input type="text" name="remarks[{{ $student->id }}]" value="{{ old('remarks.'.$student->id) }}" class="form-control form-control-sm" maxlength="255" placeholder="Optional note" aria-label="Remarks for {{ $student->fullName() }}" @disabled($session?->isLocked())>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @unless ($session?->isLocked())
                <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small text-muted">
                        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Absence SMS is queued only for guardians with a verified phone number. Delivery depends on a configured SMS gateway.
                    </div>
                    <button class="btn btn-primary"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Save attendance</button>
                </div>
            @endunless
        </div>
    </form>
@elseif (! $section)
    <div class="card">
        <div class="card-body">
            <x-empty-state icon="calendar-check">Select a section (and optional subject and date) to load the student roster.</x-empty-state>
        </div>
    </div>
@endif
@endsection

@push('scripts')
    <script src="{{ asset('assets/attendance-offline.js') }}"></script>
@endpush
