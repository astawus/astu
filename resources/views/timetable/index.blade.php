@extends('layouts.app')

@section('title', 'Timetable')
@section('header', 'Timetable')
@section('subtitle', 'Weekly periods per section with section, teacher and classroom conflict detection.')

@section('actions')
    @if ($section && $year)
        <a href="{{ route('timetable.pdf', ['section_id' => $section->id]) }}" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Download PDF</a>
    @endif
    <a href="{{ route('timetable.substitutions.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Substitutions</a>
    @can('academic.view')
        <a href="{{ route('academic.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i>Academic setup</a>
    @endcan
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label">Section</label>
                <select name="section_id" class="form-select form-select-sm" data-auto-submit aria-label="Section">
                    @forelse ($sections as $item)
                        <option value="{{ $item->id }}" @selected($section?->id == $item->id)>{{ $item->gradeLevel?->name }} {{ $item->name }}</option>
                    @empty
                        <option value="">No sections configured</option>
                    @endforelse
                </select>
            </div>
            <div class="col-md-7 small text-muted">
                @if ($year)
                    Academic year: <strong>{{ $year->name }}</strong>
                @else
                    <span class="text-danger">No academic year is set. Create a current academic year in academic setup first.</span>
                @endif
            </div>
        </form>
    </div>
</div>

@if ($section && $year)
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-calendar3 me-1" aria-hidden="true"></i> {{ $section->gradeLevel?->name }} {{ $section->name }} · weekly timetable</span>
                    <span class="badge-soft blue">{{ $sessions->count() }} period(s)</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0" data-no-mobile-table>
                        <thead>
                            <tr class="table-light">
                                <th scope="col" class="iems-w-110">Time</th>
                                @foreach ($days as $day)
                                    <th scope="col">{{ $day }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $times = $sessions->map(fn ($s) => \Illuminate\Support\Str::substr($s->start_time, 0, 5).'-'.\Illuminate\Support\Str::substr($s->end_time, 0, 5))->unique()->sort()->values();
                            @endphp
                            @forelse ($times as $slot)
                                @php([$start, $end] = explode('-', $slot))
                                <tr>
                                    <td class="small fw-semibold">{{ $start }}<br>{{ $end }}</td>
                                    @foreach ($days as $dayNumber => $dayName)
                                        @php($period = $sessions->first(fn ($s) => (int) $s->day_of_week === $dayNumber && \Illuminate\Support\Str::substr($s->start_time, 0, 5) === $start))
                                        <td class="small iems-minw-130">
                                            @if ($period)
                                                <div class="fw-semibold">{{ $period->subject?->name }}</div>
                                                <div class="text-muted">{{ $period->teacher?->titledName() ?? 'No teacher' }}</div>
                                                <div class="text-muted">{{ $period->classroom?->name }}</div>
                                                @can('timetable.manage')
                                                    <form method="POST" action="{{ route('timetable.destroy', $period) }}" data-confirm="Remove this period?" class="mt-1">
                                                        @csrf @method('DELETE')
                                                        <button class="btn btn-sm btn-link text-danger p-0 small">Remove</button>
                                                    </form>
                                                @endcan
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr><td colspan="8"><x-empty-state icon="calendar-x">No timetable periods for this section yet.</x-empty-state></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            @can('timetable.manage')
                <div class="card">
                    <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Add period</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('timetable.store') }}" class="row g-2">
                            @csrf
                            <input type="hidden" name="academic_year_id" value="{{ $year->id }}">
                            <input type="hidden" name="section_id" value="{{ $section->id }}">
                            <div class="col-12">
                                <label class="form-label">Subject *</label>
                                <select name="subject_id" class="form-select form-select-sm" required aria-label="Subject">
                                    @foreach ($subjects as $subject)
                                        <option value="{{ $subject->id }}">{{ $subject->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Teacher</label>
                                <select name="teacher_id" class="form-select form-select-sm" aria-label="Teacher">
                                    <option value="">Unassigned</option>
                                    @foreach ($teachers as $teacher)
                                        <option value="{{ $teacher->id }}" @selected(old('teacher_id') == $teacher->id)>{{ $teacher->titledName() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Classroom</label>
                                <select name="classroom_id" class="form-select form-select-sm" aria-label="Classroom">
                                    <option value="">No room</option>
                                    @foreach ($classrooms as $classroom)
                                        <option value="{{ $classroom->id }}">{{ $classroom->name }}{{ $classroom->capacity ? ' ('.$classroom->capacity.' seats)' : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Day *</label>
                                <select name="day_of_week" class="form-select form-select-sm" required aria-label="Day">
                                    @foreach ($days as $value => $label)
                                        <option value="{{ $value }}" @selected(old('day_of_week') == $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6"><label class="form-label">Start *</label><input type="time" name="start_time" value="{{ old('start_time', '08:00') }}" class="form-control form-control-sm" required aria-label="Start"></div>
                            <div class="col-6"><label class="form-label">End *</label><input type="time" name="end_time" value="{{ old('end_time', '08:45') }}" class="form-control form-control-sm" required aria-label="End"></div>
                            <div class="col-12 d-grid"><button class="btn btn-sm btn-primary">Add period</button></div>
                        </form>
                    </div>
                </div>
            @endcan
        </div>
    </div>
@else
    <div class="card"><div class="card-body"><x-empty-state icon="calendar3">{{ $sections->isEmpty() ? 'No sections exist yet. Create grades and sections in academic setup.' : 'Select a section with a current academic year to view its timetable.' }}</x-empty-state></div></div>
@endif
@endsection
