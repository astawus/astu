@extends('layouts.app')

@section('title', 'Academic setup')
@section('header', 'Academic setup')
@section('subtitle', 'Academic years, terms, grades, sections, subjects, classrooms and grading.')

@php($canManage = auth()->user()->hasPermission('academic.manage'))

@section('content')
<ul class="nav nav-tabs mb-4" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tab-years"><i class="bi bi-calendar-range me-1" aria-hidden="true"></i>Years & terms</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-grades"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i>Grades & sections</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-subjects"><i class="bi bi-journal-bookmark me-1" aria-hidden="true"></i>Subjects</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-classrooms"><i class="bi bi-door-open me-1" aria-hidden="true"></i>Classrooms</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-grading"><i class="bi bi-award me-1" aria-hidden="true"></i>Grading scale</a></li>
</ul>

<div class="tab-content">
    {{-- Years & terms --}}
    <div class="tab-pane fade show active" id="tab-years">
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-calendar-range me-1" aria-hidden="true"></i> Academic years</span>
                        <span class="badge-soft blue">{{ $years->count() }} total</span>
                    </div>
                    <div class="list-group list-group-flush">
                        @forelse ($years as $year)
                            <div class="list-group-item">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <div>
                                        <div class="fw-semibold">
                                            {{ $year->name }}
                                            @if ($year->is_current)<span class="badge-soft green ms-1">Current</span>@endif
                                            @if ($year->status === 'archived')<span class="badge-soft gray ms-1">Archived</span>@endif
                                        </div>
                                        <small class="text-muted">{{ $year->start_date->format('d M Y') }} → {{ $year->end_date->format('d M Y') }} · {{ $year->terms->count() }} term(s)</small>
                                    </div>
                                    @if ($canManage)
                                        <div class="d-flex gap-1 align-items-start">
                                            @unless ($year->is_current)
                                                <form method="POST" action="{{ route('academic.years.activate', $year) }}">@csrf<button class="btn btn-sm btn-outline-success">Activate</button></form>
                                            @endunless
                                            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#yearEdit{{ $year->id }}">Edit</button>
                                            <form method="POST" action="{{ route('academic.years.destroy', $year) }}" data-confirm="Archive or delete this academic year?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">{{ $year->status === 'archived' ? 'Delete' : 'Archive' }}</button></form>
                                        </div>
                                    @endif
                                </div>

                                @if ($canManage)
                                    <div class="collapse mt-3" id="yearEdit{{ $year->id }}">
                                        <form method="POST" action="{{ route('academic.years.update', $year) }}" class="row g-2 align-items-end">
                                            @csrf @method('PUT')
                                            <div class="col-md-4"><label class="form-label">Name</label><input name="name" value="{{ $year->name }}" class="form-control form-control-sm" required aria-label="Name"></div>
                                            <div class="col-md-3"><label class="form-label">Opens</label><input type="date" name="start_date" value="{{ $year->start_date->format('Y-m-d') }}" class="form-control form-control-sm" required aria-label="Opens"></div>
                                            <div class="col-md-3"><label class="form-label">Closes</label><input type="date" name="end_date" value="{{ $year->end_date->format('Y-m-d') }}" class="form-control form-control-sm" required aria-label="Closes"></div>
                                            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Save</button></div>
                                        </form>
                                    </div>
                                @endif

                                @if ($year->terms->isNotEmpty())
                                    <div class="mt-2 ps-2 border-start border-2">
                                        @foreach ($year->terms as $term)
                                            <div class="d-flex flex-wrap justify-content-between align-items-center py-1">
                                                <small>
                                                    <strong>{{ $term->name }}</strong>
                                                    <span class="text-muted">({{ $term->start_date->format('d M') }} – {{ $term->end_date->format('d M Y') }})</span>
                                                    @if ($term->is_current)<span class="badge-soft green ms-1">Current</span>@endif
                                                </small>
                                                @if ($canManage)
                                                    <span class="d-flex gap-1">
                                                        <form method="POST" action="{{ route('academic.terms.update', $term) }}" class="d-flex gap-1">
                                                            @csrf @method('PUT')
                                                            <input type="hidden" name="name" value="{{ $term->name }}">
                                                            <input type="hidden" name="start_date" value="{{ $term->start_date->format('Y-m-d') }}">
                                                            <input type="hidden" name="end_date" value="{{ $term->end_date->format('Y-m-d') }}">
                                                            <input type="hidden" name="is_current" value="1">
                                                            <button class="btn btn-sm btn-link p-0" @disabled($term->is_current)>Set current</button>
                                                        </form>
                                                        <form method="POST" action="{{ route('academic.terms.destroy', $term) }}" data-confirm="Delete this term?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0">Delete</button></form>
                                                    </span>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @empty
                            <div class="list-group-item"><div class="empty-state"><i class="bi bi-calendar-x" aria-hidden="true"></i>No academic years yet.</div></div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                @if ($canManage)
                    <div class="card mb-4">
                        <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Add academic year</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('academic.years.store') }}" class="row g-2">
                                @csrf
                                <div class="col-12"><label class="form-label">Name</label><input name="name" class="form-control form-control-sm" placeholder="e.g. 2026/2027" value="{{ old('name') }}" required aria-label="Name"></div>
                                <div class="col-6"><label class="form-label">Opening date</label><input type="date" name="start_date" class="form-control form-control-sm" value="{{ old('start_date') }}" required aria-label="Opening date"></div>
                                <div class="col-6"><label class="form-label">Closing date</label><input type="date" name="end_date" class="form-control form-control-sm" value="{{ old('end_date') }}" required aria-label="Closing date"></div>
                                <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_current" value="1" id="yearCurrent" checked><label class="form-check-label small" for="yearCurrent">Set as current academic year</label></div></div>
                                <div class="col-12"><button class="btn btn-sm btn-primary">Create academic year</button></div>
                            </form>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Add term</div>
                        <div class="card-body">
                            @if ($years->isEmpty())
                                <p class="text-muted small mb-0">Create an academic year first.</p>
                            @else
                                <form method="POST" action="{{ route('academic.terms.store') }}" class="row g-2">
                                    @csrf
                                    <div class="col-12"><label class="form-label">Academic year</label><select name="academic_year_id" class="form-select form-select-sm" required aria-label="Academic year">@foreach ($years as $year)<option value="{{ $year->id }}">{{ $year->name }}</option>@endforeach</select></div>
                                    <div class="col-7"><label class="form-label">Term name</label><input name="name" class="form-control form-control-sm" placeholder="Term 1" required aria-label="Term name"></div>
                                    <div class="col-5"><label class="form-label">Order</label><input type="number" name="sequence" class="form-control form-control-sm" min="1" max="10" value="1" required aria-label="Order"></div>
                                    <div class="col-6"><label class="form-label">Starts</label><input type="date" name="start_date" class="form-control form-control-sm" required aria-label="Starts"></div>
                                    <div class="col-6"><label class="form-label">Ends</label><input type="date" name="end_date" class="form-control form-control-sm" required aria-label="Ends"></div>
                                    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_current" value="1" id="termCurrent"><label class="form-check-label small" for="termCurrent">Set as current term</label></div></div>
                                    <div class="col-12"><button class="btn btn-sm btn-primary">Add term</button></div>
                                </form>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Grades & sections --}}
    <div class="tab-pane fade" id="tab-grades">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="text-muted small">The platform supports Grades 7–12. Grade levels are limited to the 7–12 range.</div>
            @if ($canManage && $grades->isEmpty())
                <form method="POST" action="{{ route('academic.grades.quick') }}">@csrf<button class="btn btn-sm btn-primary"><i class="bi bi-magic me-1" aria-hidden="true"></i> Quick-create Grades 7–12</button></form>
            @endif
        </div>

        <div class="row g-4">
            @forelse ($grades as $grade)
                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-mortarboard me-1" aria-hidden="true"></i> {{ $grade->name }}</span>
                            <span class="badge-soft blue">{{ $grade->sections->count() }} section(s)</span>
                        </div>
                        <div class="card-body">
                            @if ($grade->sections->isEmpty())
                                <p class="text-muted small">No sections yet.</p>
                            @else
                                <div class="table-responsive mb-3">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead><tr><th scope="col">Section</th><th scope="col">Class teacher</th><th scope="col" class="text-end">Capacity</th><th scope="col"></th></tr></thead>
                                        <tbody>
                                        @foreach ($grade->sections as $section)
                                            <tr>
                                                <td class="fw-semibold">{{ $section->name }}</td>
                                                <td class="small">{{ $section->classTeacher?->fullName() ?? '—' }}</td>
                                                <td class="text-end small">{{ $section->capacity ?? '—' }}</td>
                                                <td class="text-end">
                                                    @if ($canManage)
                                                        <form method="POST" action="{{ route('academic.sections.destroy', $section) }}" data-confirm="Delete section {{ $section->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0">Delete</button></form>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif

                            @if ($canManage)
                                <form method="POST" action="{{ route('academic.sections.store') }}" class="row g-2 align-items-end">
                                    @csrf
                                    <input type="hidden" name="grade_level_id" value="{{ $grade->id }}">
                                    <div class="col-3"><label class="form-label">Section</label><input name="name" class="form-control form-control-sm" placeholder="A" required aria-label="Section"></div>
                                    <div class="col-3"><label class="form-label">Capacity</label><input type="number" name="capacity" class="form-control form-control-sm" min="1" max="200" aria-label="Capacity"></div>
                                    <div class="col-6"><label class="form-label">Class teacher</label>
                                        <select name="class_teacher_id" class="form-select form-select-sm" aria-label="Class teacher">
                                            <option value="">— None —</option>
                                            @foreach ($teachers as $teacher)<option value="{{ $teacher->id }}">{{ $teacher->fullName() }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div class="col-12 d-flex gap-2 align-items-center">
                                        <button class="btn btn-sm btn-outline-primary">+ Add section</button>
                                        <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-auto" data-bs-toggle="collapse" data-bs-target="#gradeEdit{{ $grade->id }}">Edit grade</button>
                                        <form method="POST" action="{{ route('academic.grades.destroy', $grade) }}" data-confirm="Delete {{ $grade->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0">Delete grade</button></form>
                                    </div>
                                </form>
                                <div class="collapse mt-2" id="gradeEdit{{ $grade->id }}">
                                    <form method="POST" action="{{ route('academic.grades.update', $grade) }}" class="row g-2 align-items-end">
                                        @csrf @method('PUT')
                                        <div class="col-5"><label class="form-label">Name</label><input name="name" value="{{ $grade->name }}" class="form-control form-control-sm" required aria-label="Name"></div>
                                        <div class="col-4"><label class="form-label">Level</label><input type="number" name="level" value="{{ $grade->level }}" min="7" max="12" class="form-control form-control-sm" required aria-label="Level"></div>
                                        <div class="col-3"><button class="btn btn-sm btn-primary w-100">Save</button></div>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12"><div class="card"><div class="empty-state"><i class="bi bi-diagram-3" aria-hidden="true"></i>No grades configured yet. Use “Quick-create Grades 7–12” or add grades individually below.</div></div></div>
            @endforelse
        </div>

        @if ($canManage)
            <div class="card mt-4">
                <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Add a grade level</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('academic.grades.store') }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-4"><label class="form-label">Grade name</label><input name="name" class="form-control form-control-sm" placeholder="Grade 7" value="{{ old('name') }}" required aria-label="Grade name"></div>
                        <div class="col-md-3"><label class="form-label">Level (7–12)</label><input type="number" name="level" min="7" max="12" class="form-control form-control-sm" value="{{ old('level') }}" required aria-label="Level (7–12)"></div>
                        <div class="col-md-3"><button class="btn btn-sm btn-primary">Add grade</button></div>
                    </form>
                </div>
            </div>
        @endif
    </div>

    {{-- Subjects --}}
    <div class="tab-pane fade" id="tab-subjects">
        <div class="row g-4">
            @if ($canManage)
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Add subject</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('academic.subjects.store') }}" class="row g-2">
                                @csrf
                                <div class="col-8"><label class="form-label">Subject name</label><input name="name" class="form-control form-control-sm" value="{{ old('name') }}" required aria-label="Subject name"></div>
                                <div class="col-4"><label class="form-label">Code</label><input name="code" class="form-control form-control-sm text-uppercase" value="{{ old('code') }}" required aria-label="Code"></div>
                                <div class="col-12"><label class="form-label">Grade (optional)</label><select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade (optional)"><option value="">All grades / general</option>@foreach ($grades as $grade)<option value="{{ $grade->id }}">{{ $grade->name }}</option>@endforeach</select></div>
                                <div class="col-6"><label class="form-label">Category</label><input name="category" class="form-control form-control-sm" placeholder="Core / Elective" value="{{ old('category') }}" aria-label="Category"></div>
                                <div class="col-6"><label class="form-label">Credit / weight</label><input type="number" name="credit" class="form-control form-control-sm" min="1" max="10" value="{{ old('credit') }}" aria-label="Credit / weight"></div>
                                <div class="col-6"><label class="form-label">Max marks</label><input type="number" step="0.01" name="max_marks" class="form-control form-control-sm" value="{{ old('max_marks', 100) }}" required aria-label="Max marks"></div>
                                <div class="col-6"><label class="form-label">Pass marks</label><input type="number" step="0.01" name="pass_marks" class="form-control form-control-sm" value="{{ old('pass_marks', 50) }}" required aria-label="Pass marks"></div>
                                <div class="col-12"><button class="btn btn-sm btn-primary">Add subject</button></div>
                            </form>
                        </div>
                    </div>
                </div>
            @endif
            <div class="{{ $canManage ? 'col-lg-8' : 'col-12' }}">
                <div class="card">
                    <div class="card-header"><i class="bi bi-journal-bookmark me-1" aria-hidden="true"></i> Subject register</div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead><tr><th scope="col">Code</th><th scope="col">Subject</th><th scope="col">Grade</th><th scope="col">Category</th><th scope="col" class="text-end">Max / Pass</th><th scope="col">Status</th><th scope="col"></th></tr></thead>
                            <tbody>
                            @forelse ($subjects as $subject)
                                <tr>
                                    <td><span class="badge-soft blue">{{ $subject->code }}</span></td>
                                    <td class="fw-semibold">{{ $subject->name }}
                                        @if ($canManage)
                                            <div class="collapse mt-2" id="subjectEdit{{ $subject->id }}">
                                                <form method="POST" action="{{ route('academic.subjects.update', $subject) }}" class="row g-1">
                                                    @csrf @method('PUT')
                                                    <div class="col-6"><input name="name" value="{{ $subject->name }}" class="form-control form-control-sm" required aria-label="Subject name for {{ $subject->name }}"></div>
                                                    <div class="col-6"><input name="code" value="{{ $subject->code }}" class="form-control form-control-sm" required aria-label="Subject code for {{ $subject->name }}"></div>
                                                    <div class="col-6"><select name="grade_level_id" class="form-select form-select-sm" aria-label="Grade level for {{ $subject->name }}"><option value="">General</option>@foreach ($grades as $grade)<option value="{{ $grade->id }}" @selected($subject->grade_level_id === $grade->id)>{{ $grade->name }}</option>@endforeach</select></div>
                                                    <div class="col-6"><input name="category" value="{{ $subject->category }}" class="form-control form-control-sm" placeholder="Category" aria-label="Category for {{ $subject->name }}"></div>
                                                    <div class="col-3"><input type="number" name="credit" value="{{ $subject->credit }}" class="form-control form-control-sm" placeholder="Credit" aria-label="Credit / weight for {{ $subject->name }}"></div>
                                                    <div class="col-3"><input type="number" step="0.01" name="max_marks" value="{{ $subject->max_marks }}" class="form-control form-control-sm" placeholder="Max" aria-label="Max marks for {{ $subject->name }}"></div>
                                                    <div class="col-3"><input type="number" step="0.01" name="pass_marks" value="{{ $subject->pass_marks }}" class="form-control form-control-sm" placeholder="Pass" aria-label="Pass marks for {{ $subject->name }}"></div>
                                                    <div class="col-3"><select name="status" class="form-select form-select-sm" aria-label="Status for {{ $subject->name }}"><option value="active" @selected($subject->status === 'active')>Active</option><option value="archived" @selected($subject->status === 'archived')>Archived</option></select></div>
                                                    <div class="col-12"><button class="btn btn-sm btn-primary">Save subject</button></div>
                                                </form>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="small">{{ $subject->gradeLevel?->name ?? 'General' }}</td>
                                    <td class="small">{{ $subject->category ?: '—' }}</td>
                                    <td class="text-end small">{{ rtrim(rtrim($subject->max_marks, '0'), '.') }} / {{ rtrim(rtrim($subject->pass_marks, '0'), '.') }}</td>
                                    <td><span class="badge-soft {{ $subject->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($subject->status) }}</span></td>
                                    <td class="text-end text-nowrap">
                                        @if ($canManage)
                                            <button class="btn btn-sm btn-link p-0" data-bs-toggle="collapse" data-bs-target="#subjectEdit{{ $subject->id }}">Edit</button>
                                            <form method="POST" action="{{ route('academic.subjects.destroy', $subject) }}" class="d-inline" data-confirm="Delete or archive this subject?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0">Delete</button></form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7"><div class="empty-state"><i class="bi bi-journal" aria-hidden="true"></i>No subjects registered yet.</div></td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Classrooms --}}
    <div class="tab-pane fade" id="tab-classrooms">
        <div class="row g-4">
            @if ($canManage)
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Add classroom</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('academic.classrooms.store') }}" class="row g-2">
                                @csrf
                                <div class="col-12"><label class="form-label">Room name</label><input name="name" class="form-control form-control-sm" placeholder="Block A – Room 12" required aria-label="Room name"></div>
                                <div class="col-6"><label class="form-label">Capacity</label><input type="number" name="capacity" min="1" max="500" class="form-control form-control-sm" aria-label="Capacity"></div>
                                <div class="col-6"><label class="form-label">Location</label><input name="location" class="form-control form-control-sm" aria-label="Location"></div>
                                <div class="col-12"><button class="btn btn-sm btn-primary">Add classroom</button></div>
                            </form>
                        </div>
                    </div>
                </div>
            @endif
            <div class="{{ $canManage ? 'col-lg-8' : 'col-12' }}">
                <div class="card">
                    <div class="card-header"><i class="bi bi-door-open me-1" aria-hidden="true"></i> Classrooms</div>
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead><tr><th scope="col">Name</th><th scope="col">Location</th><th scope="col" class="text-end">Capacity</th><th scope="col"></th></tr></thead>
                            <tbody>
                            @forelse ($classrooms as $room)
                                <tr>
                                    <td class="fw-semibold">{{ $room->name }}</td>
                                    <td>{{ $room->location ?: '—' }}</td>
                                    <td class="text-end">{{ $room->capacity ?? '—' }}</td>
                                    <td class="text-end">
                                        @if ($canManage)
                                            <form method="POST" action="{{ route('academic.classrooms.destroy', $room) }}" data-confirm="Delete this classroom?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0">Delete</button></form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4"><div class="empty-state"><i class="bi bi-door-closed" aria-hidden="true"></i>No classrooms registered.</div></td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Grading --}}
    <div class="tab-pane fade" id="tab-grading">
        <div class="card">
            <div class="card-header"><i class="bi bi-award me-1" aria-hidden="true"></i> Grading scale</div>
            <div class="card-body">
                @if ($gradingScale)
                    <p class="text-muted small">Grades are calculated from percentages. Adjust the scale to match your school's approved policy. Ranges must not overlap.</p>
                    @if ($canManage)
                        <form method="POST" action="{{ route('academic.grading.update') }}">
                            @csrf
                            <div class="row g-2 align-items-end mb-3">
                                <div class="col-md-5"><label class="form-label">Scale name</label><input name="name" value="{{ $gradingScale->name }}" class="form-control form-control-sm" required aria-label="Scale name"></div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead><tr><th scope="col">Min %</th><th scope="col">Max %</th><th scope="col">Grade</th><th scope="col">Grade point</th><th scope="col">Remark</th></tr></thead>
                                    <tbody>
                                    @foreach ($gradingScale->rules as $i => $rule)
                                        <tr>
                                            <td><input type="number" step="0.01" name="rules[{{ $i }}][min]" value="{{ $rule->min_score }}" class="form-control form-control-sm" required aria-label="Minimum score (%) for grade {{ $loop->iteration }}"></td>
                                            <td><input type="number" step="0.01" name="rules[{{ $i }}][max]" value="{{ $rule->max_score }}" class="form-control form-control-sm" required aria-label="Maximum score (%) for grade {{ $loop->iteration }}"></td>
                                            <td><input name="rules[{{ $i }}][grade]" value="{{ $rule->grade }}" class="form-control form-control-sm" required aria-label="Grade letter for rule {{ $loop->iteration }}"></td>
                                            <td><input type="number" step="0.01" name="rules[{{ $i }}][point]" value="{{ $rule->grade_point }}" class="form-control form-control-sm" aria-label="Grade point for rule {{ $loop->iteration }}"></td>
                                            <td><input name="rules[{{ $i }}][remark]" value="{{ $rule->remark }}" class="form-control form-control-sm" aria-label="Remark for rule {{ $loop->iteration }}"></td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <button class="btn btn-sm btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i> Save grading scale</button>
                        </form>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th scope="col">Min %</th><th scope="col">Max %</th><th scope="col">Grade</th><th scope="col">Remark</th></tr></thead>
                                <tbody>@foreach ($gradingScale->rules as $rule)<tr><td>{{ $rule->min_score }}</td><td>{{ $rule->max_score }}</td><td>{{ $rule->grade }}</td><td>{{ $rule->remark }}</td></tr>@endforeach</tbody>
                            </table>
                        </div>
                    @endif
                @else
                    <div class="empty-state"><i class="bi bi-award" aria-hidden="true"></i>No grading scale configured for this school.</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
