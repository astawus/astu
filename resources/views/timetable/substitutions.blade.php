@extends('layouts.app')

@section('title', 'Timetable substitutions')
@section('header', 'Timetable substitutions')
@section('subtitle', 'Record absent-teacher cover requests and assign substitutes without timetable conflicts.')

@section('actions')
    @can('timetable.view')
        <a href="{{ route('timetable.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>Timetable</a>
    @endcan
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('timetable.substitutions.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Date</label>
                <input type="date" name="date" value="{{ $dateString }}" class="form-control form-control-sm" aria-label="Date">
            </div>
            <div class="col-md-4">
                <label class="form-label">Section</label>
                <select name="section_id" class="form-select form-select-sm" aria-label="Section">
                    <option value="">All sections</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected($sectionId == $section->id)>{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Show cover</button></div>
            <div class="col-md-2 small text-muted">
                {{ $date->format('l') }}
                @if ($year)
                    <div>{{ $year->name }}</div>
                @endif
            </div>
        </form>
    </div>
</div>

@if (! $year)
    <div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-calendar-x" aria-hidden="true"></i>No academic year is set. Create a current academic year in academic setup first.</div></div></div>
@else
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i> Substitutions on {{ $date->format('d M Y') }}</span>
            <span class="badge-soft blue">{{ $substitutions->count() }} record(s)</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col" class="iems-w-110">Time</th>
                        <th scope="col">Class</th>
                        <th scope="col">Subject</th>
                        <th scope="col">Absent teacher</th>
                        <th scope="col">Substitute</th>
                        <th scope="col">Reason</th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($substitutions as $substitution)
                        @php($session = $substitution->session)
                        <tr>
                            <td class="small fw-semibold">
                                {{ \Illuminate\Support\Str::substr($session?->start_time ?? '', 0, 5) }}<br>
                                {{ \Illuminate\Support\Str::substr($session?->end_time ?? '', 0, 5) }}
                            </td>
                            <td class="small">{{ $session?->section?->gradeLevel?->name }} {{ $session?->section?->name }}</td>
                            <td class="small">{{ $session?->subject?->name }}</td>
                            <td class="small">{{ $substitution->absentTeacher?->fullName() ?? 'Unknown' }}</td>
                            <td class="small">
                                @if ($substitution->isAssigned())
                                    <span class="badge-soft green">{{ $substitution->substituteTeacher?->fullName() }}</span>
                                @else
                                    <span class="badge-soft amber">Pending - unassigned</span>
                                @endif
                            </td>
                            <td class="small text-muted">{{ $substitution->reason ?: '-' }}</td>
                            <td class="text-end">
                                @can('timetable.substitutions')
                                    <div class="d-flex flex-wrap justify-content-end gap-2">
                                        <form method="POST" action="{{ route('timetable.substitutions.assign', $substitution) }}" class="d-flex gap-1">
                                            @csrf
                                            <select name="substitute_teacher_id" class="form-select form-select-sm iems-maxw-190" required aria-label="Substitute teacher">
                                                <option value="">Select substitute</option>
                                                @foreach ($teachers as $teacher)
                                                    @continue($teacher->id === $substitution->absent_teacher_id)
                                                    <option value="{{ $teacher->id }}" @selected($substitution->substitute_teacher_id === $teacher->id)>{{ $teacher->fullName() }}</option>
                                                @endforeach
                                            </select>
                                            <button class="btn btn-sm btn-outline-primary">{{ $substitution->isAssigned() ? 'Update' : 'Assign' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('timetable.substitutions.destroy', $substitution) }}" data-confirm="Remove this substitution record?">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger">Remove</button>
                                        </form>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="empty-state"><i class="bi bi-arrow-left-right" aria-hidden="true"></i>No substitutions recorded for this date.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-calendar-week me-1" aria-hidden="true"></i> Scheduled periods on {{ $date->format('l') }}</span>
            <span class="badge-soft blue">{{ $sessions->count() }} period(s)</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col" class="iems-w-110">Time</th>
                        <th scope="col">Class</th>
                        <th scope="col">Subject</th>
                        <th scope="col">Regular teacher</th>
                        <th scope="col">Cover</th>
                        <th scope="col">Request substitution</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sessions as $session)
                        @php($substitution = $substitutions->get($session->id))
                        <tr>
                            <td class="small fw-semibold">
                                {{ \Illuminate\Support\Str::substr($session->start_time, 0, 5) }}<br>
                                {{ \Illuminate\Support\Str::substr($session->end_time, 0, 5) }}
                            </td>
                            <td class="small">{{ $session->section?->gradeLevel?->name }} {{ $session->section?->name }}</td>
                            <td class="small">
                                {{ $session->subject?->name }}
                                @if ($session->classroom)
                                    <div class="text-muted">{{ $session->classroom->name }}</div>
                                @endif
                            </td>
                            <td class="small">
                                @if ($session->teacher)
                                    {{ $session->teacher->fullName() }}
                                @else
                                    <span class="badge-soft gray">No teacher assigned</span>
                                @endif
                            </td>
                            <td class="small">
                                @if ($substitution)
                                    <span class="badge-soft {{ $substitution->isAssigned() ? 'green' : 'amber' }}">{{ $substitution->statusLabel() }}</span>
                                    @if ($substitution->isAssigned())
                                        <div class="text-muted">{{ $substitution->substituteTeacher?->fullName() }}</div>
                                    @endif
                                @elseif ($session->teacher_id === null)
                                    <span class="badge-soft gray">Not eligible</span>
                                @else
                                    <span class="badge-soft gray">Not requested</span>
                                @endif
                            </td>
                            <td class="small">
                                @if (! $substitution && $session->teacher_id !== null)
                                    @can('timetable.substitutions')
                                        <form method="POST" action="{{ route('timetable.substitutions.store') }}" class="row g-1">
                                            @csrf
                                            <input type="hidden" name="timetable_session_id" value="{{ $session->id }}">
                                            <input type="hidden" name="date" value="{{ $dateString }}">
                                            <div class="col-md-4">
                                                <select name="substitute_teacher_id" class="form-select form-select-sm" aria-label="Substitute teacher">
                                                    <option value="">Unassigned (pending)</option>
                                                    @foreach ($teachers as $teacher)
                                                        @continue($teacher->id === $session->teacher_id)
                                                        <option value="{{ $teacher->id }}">{{ $teacher->fullName() }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-5">
                                                <input name="reason" class="form-control form-control-sm" placeholder="Reason (optional)" maxlength="255" aria-label="Reason for substitution">
                                            </div>
                                            <div class="col-md-3 d-grid">
                                                <button class="btn btn-sm btn-outline-primary">Record</button>
                                            </div>
                                        </form>
                                    @else
                                        <span class="text-muted">No permission</span>
                                    @endcan
                                @elseif ($substitution)
                                    <span class="text-muted">Recorded above</span>
                                @else
                                    <span class="text-muted">Assign a teacher to this period first</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty-state"><i class="bi bi-calendar-x" aria-hidden="true"></i>No timetable periods are scheduled for {{ $date->format('l') }}.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
