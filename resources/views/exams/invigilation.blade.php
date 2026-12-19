@extends('layouts.app')

@section('title', 'Invigilation roster')
@section('header', 'Invigilation roster')
@section('subtitle', $exam->title.' - '.($exam->subject?->name ?? 'Subject').' - '.($exam->gradeLevel?->name ?? '').' '.($exam->section?->name ?? ''))

@section('actions')
    <a href="{{ route('exams.show', $exam) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Examination</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="card mb-4">
    <div class="card-body">
        <div class="row g-3 small">
            <div class="col-md-4">
                <div class="text-muted">Examination</div>
                <div class="fw-semibold">{{ $exam->title }}</div>
                <div>{{ $exam->subject?->name }} - {{ $exam->gradeLevel?->name }} {{ $exam->section?->name }}</div>
            </div>
            <div class="col-md-2">
                <div class="text-muted">Exam date</div>
                <div class="fw-semibold">{{ $exam->exam_date?->format('d M Y') ?? 'TBA' }}</div>
            </div>
            <div class="col-md-2">
                <div class="text-muted">Duration</div>
                <div class="fw-semibold">{{ $exam->duration_minutes ? $exam->duration_minutes.' min' : '-' }}</div>
            </div>
            <div class="col-md-2">
                <div class="text-muted">Status</div>
                <div>@include('exams._status', ['exam' => $exam])</div>
            </div>
            <div class="col-md-2">
                <div class="text-muted">Assigned</div>
                <div class="fw-semibold">{{ $invigilations->count() }} teacher(s)</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-person-check me-1" aria-hidden="true"></i> Invigilation roster</span>
                <span class="badge-soft blue">{{ $invigilations->count() }} assignment(s)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr><th scope="col">#</th><th scope="col">Teacher</th><th scope="col">Role</th><th scope="col">Room</th><th scope="col">Notes</th><th scope="col" class="text-end"></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($invigilations as $index => $invigilation)
                            @php($other = $otherInvigilations->get($invigilation->teacher_id) ?? collect())
                            <tr>
                                <td class="text-muted small">{{ $index + 1 }}</td>
                                <td class="small">
                                    <div class="fw-semibold">{{ $invigilation->teacher?->fullName() ?? 'Unknown' }}</div>
                                    @if ($other->isNotEmpty())
                                        <div class="text-warning-emphasis">
                                            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Also assigned on {{ $exam->exam_date?->format('d M Y') }}: {{ $other->pluck('exam.title')->filter()->join(', ') }}
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge-soft {{ $invigilation->role === 'lead_invigilator' ? 'blue' : 'gray' }}">{{ $invigilation->roleLabel() }}</span>
                                </td>
                                <td class="small">{{ $invigilation->classroom?->name ?? '-' }}</td>
                                <td class="small text-muted">{{ $invigilation->notes ?: '-' }}</td>
                                <td class="text-end">
                                    @if ($canManage)
                                        <form method="POST" action="{{ route('exams.invigilation.destroy', [$exam, $invigilation]) }}" data-confirm="Remove this teacher from the invigilation roster?">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger">Remove</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><div class="empty-state"><i class="bi bi-person-plus" aria-hidden="true"></i>No invigilators assigned to this examination yet.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        @if ($canManage)
            <div class="card">
                <div class="card-header"><i class="bi bi-person-plus me-1" aria-hidden="true"></i> Assign invigilator</div>
                <div class="card-body">
                    @php($availableTeachers = $teachers->reject(fn ($teacher) => $invigilations->contains('teacher_id', $teacher->id)))
                    @if ($availableTeachers->isEmpty())
                        <p class="small text-muted mb-0">Every active teacher is already assigned to this examination. Remove someone from the roster before adding another teacher.</p>
                    @else
                        <form method="POST" action="{{ route('exams.invigilation.store', $exam) }}" class="row g-2">
                            @csrf
                            <div class="col-12">
                                <label class="form-label">Teacher *</label>
                                <select name="teacher_id" class="form-select form-select-sm" required aria-label="Teacher">
                                    <option value="">Select teacher</option>
                                    @foreach ($availableTeachers as $teacher)
                                        <option value="{{ $teacher->id }}" @selected(old('teacher_id') == $teacher->id)>{{ $teacher->fullName() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Role *</label>
                                <select name="role" class="form-select form-select-sm" required aria-label="Role">
                                    @foreach ($roles as $value => $label)
                                        <option value="{{ $value }}" @selected(old('role', 'invigilator') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Room</label>
                                <select name="classroom_id" class="form-select form-select-sm" aria-label="Room">
                                    <option value="">No room specified</option>
                                    @foreach ($classrooms as $classroom)
                                        <option value="{{ $classroom->id }}" @selected(old('classroom_id') == $classroom->id)>{{ $classroom->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <input name="notes" value="{{ old('notes') }}" class="form-control form-control-sm" maxlength="255" placeholder="Optional" aria-label="Notes">
                            </div>
                            <div class="col-12 d-grid">
                                <button class="btn btn-sm btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Assign invigilator</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        @else
            <div class="card"><div class="card-body small text-muted">
                You can view this roster but not change it. Assigning invigilators requires the <code>exams.invigilation</code> permission.
            </div></div>
        @endif
    </div>
</div>
@endsection
