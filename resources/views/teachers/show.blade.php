@extends('layouts.app')

@section('title', $teacher->fullName())
@section('header', $teacher->fullName())
@section('subtitle', $teacher->employee_no.' · '.($teacher->specialization ?? $teacher->qualification ?? 'Teacher'))

@section('actions')
    @unless ($teacher->user_id)
        @can('teachers.manage')
            <form method="POST" action="{{ route('teachers.account', $teacher) }}">@csrf<button class="btn btn-sm btn-primary"><i class="bi bi-person-badge me-1" aria-hidden="true"></i>Create portal account</button></form>
        @endcan
    @else
        <span class="badge-soft green align-self-center">Portal: {{ $teacher->user?->username }}</span>
    @endunless
    <a href="{{ route('teachers.index') }}" class="btn btn-sm btn-outline-secondary">Back</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-person me-1" aria-hidden="true"></i> Profile</span>
                <span class="badge-soft {{ $teacher->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($teacher->status) }}</span>
            </div>
            <div class="card-body small">
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Gender</span><span>{{ ucfirst($teacher->gender) }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Marital status</span><span>{{ $teacher->maritalStatusLabel() }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Timetable name</span><span>{{ $teacher->titledName() }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Phone</span><span>{{ $teacher->phone ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Email</span><span>{{ $teacher->email ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Qualification</span><span>{{ $teacher->qualification ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Specialization</span><span>{{ $teacher->specialization ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Employed</span><span>{{ $teacher->employment_date?->format('d M Y') ?? '—' }}</span></div>
                <div class="d-flex justify-content-between py-1"><span class="text-muted">Address</span><span>{{ $teacher->address ?? '—' }}</span></div>
                @if ($teacher->user_id)
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Account status</span><span>{{ ucfirst($teacher->user?->status ?? '—') }}</span></div>
                @endif
            </div>
        </div>

        @can('teachers.manage')
            <div class="card">
                <div class="card-header"><i class="bi bi-pencil me-1" aria-hidden="true"></i> Update record</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('teachers.update', $teacher) }}" class="row g-2">
                        @csrf @method('PUT')
                        <div class="col-6"><label class="form-label">First name</label><input name="first_name" value="{{ $teacher->first_name }}" class="form-control form-control-sm" required aria-label="First name"></div>
                        <div class="col-6"><label class="form-label">Last name</label><input name="last_name" value="{{ $teacher->last_name }}" class="form-control form-control-sm" required aria-label="Last name"></div>
                        <div class="col-12"><label class="form-label">Middle name</label><input name="middle_name" value="{{ $teacher->middle_name }}" class="form-control form-control-sm" aria-label="Middle name"></div>
                        <div class="col-6"><label class="form-label">Gender</label>
                            <select name="gender" class="form-select form-select-sm" aria-label="Gender">
                                @foreach (['male', 'female', 'other'] as $gender)
                                    <option value="{{ $gender }}" @selected($teacher->gender === $gender)>{{ ucfirst($gender) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6"><label class="form-label">Marital status</label>
                            <select name="marital_status" class="form-select form-select-sm" aria-label="Marital status">
                                <option value="">Not specified</option>
                                <option value="unmarried" @selected($teacher->marital_status === 'unmarried')>Unmarried</option>
                                <option value="married" @selected($teacher->marital_status === 'married')>Married</option>
                            </select>
                        </div>
                        <div class="col-6"><label class="form-label">Status</label>
                            <select name="status" class="form-select form-select-sm" aria-label="Status">
                                @foreach (['active', 'inactive', 'suspended'] as $status)
                                    <option value="{{ $status }}" @selected($teacher->status === $status)>{{ ucfirst($status) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6"><label class="form-label">Phone</label><input name="phone" value="{{ $teacher->phone }}" class="form-control form-control-sm" aria-label="Phone"></div>
                        <div class="col-6"><label class="form-label">Email</label><input type="email" name="email" value="{{ $teacher->email }}" class="form-control form-control-sm" aria-label="Email"></div>
                        <div class="col-6"><label class="form-label">Qualification</label><input name="qualification" value="{{ $teacher->qualification }}" class="form-control form-control-sm" aria-label="Qualification"></div>
                        <div class="col-6"><label class="form-label">Specialization</label><input name="specialization" value="{{ $teacher->specialization }}" class="form-control form-control-sm" aria-label="Specialization"></div>
                        <div class="col-6"><label class="form-label">Employment date</label><input type="date" name="employment_date" value="{{ $teacher->employment_date?->format('Y-m-d') }}" class="form-control form-control-sm" aria-label="Employment date"></div>
                        <div class="col-6"><label class="form-label">Employee no.</label><input name="employee_no" value="{{ $teacher->employee_no }}" class="form-control form-control-sm" required aria-label="Employee no."></div>
                        <div class="col-12"><label class="form-label">Address</label><input name="address" value="{{ $teacher->address }}" class="form-control form-control-sm" aria-label="Address"></div>
                        <div class="col-12"><button class="btn btn-sm btn-primary">Save changes</button></div>
                    </form>
                </div>
            </div>
        @endcan
    </div>

    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Teaching assignments</div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th scope="col">Subject</th><th scope="col">Grade</th><th scope="col">Section</th><th scope="col">Year</th><th scope="col" class="text-end"></th></tr></thead>
                    <tbody>
                        @forelse ($teacher->assignments as $assignment)
                            <tr>
                                <td>{{ $assignment->subject?->name }}</td>
                                <td>{{ $assignment->gradeLevel?->name }}</td>
                                <td>{{ $assignment->section?->name }}</td>
                                <td>{{ $assignment->academicYear?->name }}</td>
                                <td class="text-end">
                                    @can('teachers.manage')
                                        <form method="POST" action="{{ route('teachers.assignments.destroy', $assignment) }}" data-confirm="Remove this assignment?">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-link text-danger p-0">Remove</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty-state icon="diagram-3">No assignments yet.</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @can('teachers.manage')
                <div class="card-body border-top">
                    <form method="POST" action="{{ route('teachers.assignments.store', $teacher) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-4">
                            <label class="form-label">Subject</label>
                            <select name="subject_id" class="form-select form-select-sm" required aria-label="Subject">
                                @foreach ($subjects as $subject)
                                    <option value="{{ $subject->id }}">{{ $subject->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Section</label>
                            <select name="section_id" class="form-select form-select-sm" required aria-label="Section">
                                @foreach ($sections as $section)
                                    <option value="{{ $section->id }}">{{ $section->gradeLevel?->name }} {{ $section->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Academic year</label>
                            <select name="academic_year_id" class="form-select form-select-sm" required aria-label="Academic year">
                                @foreach ($years as $year)
                                    <option value="{{ $year->id }}" @selected($year->is_current)>{{ $year->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Assign</button></div>
                    </form>
                </div>
            @endcan
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i> Timetable</div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead><tr><th scope="col">Day</th><th scope="col">Time</th><th scope="col">Subject</th><th scope="col">Class</th><th scope="col">Room</th></tr></thead>
                    <tbody>
                        @forelse ($timetable as $slot)
                            <tr>
                                <td>{{ ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][$slot->day_of_week] ?? $slot->day_of_week }}</td>
                                <td>{{ \Illuminate\Support\Str::substr($slot->start_time, 0, 5) }} – {{ \Illuminate\Support\Str::substr($slot->end_time, 0, 5) }}</td>
                                <td>{{ $slot->subject?->name }}</td>
                                <td>{{ $slot->section?->gradeLevel?->name }} {{ $slot->section?->name }}</td>
                                <td>{{ $slot->classroom?->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty-state icon="calendar-x">No timetable periods assigned.</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
