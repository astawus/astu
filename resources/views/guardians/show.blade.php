@extends('layouts.app')

@section('title', $guardian->full_name)
@section('header', $guardian->full_name)
@section('subtitle', 'Guardian profile, contact verification, portal account and linked students.')

@section('actions')
    @can('guardians.manage')
        <a href="{{ route('guardians.edit', $guardian) }}" class="btn btn-sm btn-primary"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit guardian</a>
    @endcan
    <a href="{{ route('guardians.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to guardians</a>
@endsection

@section('content')
@php($currentStudentLinks = $guardian->students->filter(fn ($student) => ! $student->trashed()))
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-person me-1" aria-hidden="true"></i> Contact details</span>
                @if ($guardian->isVerified())
                    <span class="badge-soft green">Phone verified</span>
                @else
                    <span class="badge-soft amber">Phone unverified</span>
                @endif
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4">Phone</dt>
                    <dd class="col-sm-8">{{ $guardian->phone }}</dd>
                    <dt class="col-sm-4">Alternate phone</dt>
                    <dd class="col-sm-8">{{ $guardian->alt_phone ?? 'Not recorded' }}</dd>
                    <dt class="col-sm-4">Email</dt>
                    <dd class="col-sm-8">{{ $guardian->email ?? 'Not recorded' }}</dd>
                    <dt class="col-sm-4">Address</dt>
                    <dd class="col-sm-8">{{ $guardian->address ?? 'Not recorded' }}</dd>
                    <dt class="col-sm-4">Language</dt>
                    <dd class="col-sm-8">{{ $guardian->language ?? 'Not recorded' }}</dd>
                    <dt class="col-sm-4">Preferred channel</dt>
                    <dd class="col-sm-8">{{ ucfirst($guardian->preferred_channel) }}</dd>
                    <dt class="col-sm-4">Phone verified</dt>
                    <dd class="col-sm-8">{{ $guardian->phone_verified_at?->format('d M Y H:i') ?? 'Not verified' }}</dd>
                </dl>
            </div>
            @can('guardians.manage')
                <div class="card-footer d-flex flex-wrap gap-2">
                    @if ($guardian->isVerified())
                        <form method="POST" action="{{ route('guardians.unverify', $guardian) }}" data-confirm="Remove phone verification? Absence SMS alerts will stop until the number is verified again.">
                            @csrf
                            <button class="btn btn-sm btn-outline-warning"><i class="bi bi-shield-slash me-1" aria-hidden="true"></i>Remove verification</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('guardians.verify', $guardian) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-success"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Verify phone</button>
                        </form>
                    @endif
                </div>
            @endcan
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-person-badge me-1" aria-hidden="true"></i> Parent portal account</div>
            <div class="card-body">
                @if ($guardian->user)
                    <dl class="row mb-0 small">
                        <dt class="col-sm-4">Username</dt>
                        <dd class="col-sm-8">{{ $guardian->user->username }}</dd>
                        <dt class="col-sm-4">Name</dt>
                        <dd class="col-sm-8">{{ $guardian->user->name }}</dd>
                        <dt class="col-sm-4">Email</dt>
                        <dd class="col-sm-8">{{ $guardian->user->email }}</dd>
                        <dt class="col-sm-4">Status</dt>
                        <dd class="col-sm-8"><span class="badge-soft {{ $guardian->user->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($guardian->user->status) }}</span></dd>
                    </dl>
                @else
                    <p class="small text-muted">No parent portal account is linked to this guardian yet. Creating an account issues a temporary password that must be changed at first login.</p>
                    @can('guardians.manage')
                        @if ($currentStudentLinks->isNotEmpty())
                            <form method="POST" action="{{ route('guardians.account', $guardian) }}">
                                @csrf
                                <button class="btn btn-sm btn-primary"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Create parent account</button>
                            </form>
                        @else
                            <div class="alert alert-warning small mb-0" role="status">A portal account cannot be created while this guardian is only linked to archived or merged student records.</div>
                        @endif
                    @endcan
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-people me-1" aria-hidden="true"></i> Linked students in this school</span>
                <span class="badge-soft blue">{{ $guardian->students->count() }} link(s)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Student</th>
                            <th scope="col">Relationship</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($guardian->students as $student)
                            <tr>
                                <td>
                                    <a href="{{ route('students.show', $student) }}" class="fw-semibold text-decoration-none">{{ $student->fullName() }}</a>
                                    <div class="small text-muted">{{ $student->student_number }}</div>
                                </td>
                                <td class="small">
                                    <div>{{ ucfirst($student->pivot->relationship ?? 'guardian') }}</div>
                                    @if ($student->pivot->is_primary)
                                        <span class="badge-soft blue">Primary</span>
                                    @endif
                                    @if ($student->pivot->is_emergency)
                                        <span class="badge-soft amber">Emergency</span>
                                    @endif
                                </td>
                                <td class="small">
                                    @if ($student->trashed())
                                        @if ($student->merged_into_student_id !== null)
                                            <span class="badge-soft purple">Merged</span>
                                            @if ($student->mergedInto)
                                                <div class="text-muted">Into {{ $student->mergedInto->student_number }}</div>
                                            @endif
                                        @else
                                            <span class="badge-soft gray">Archived</span>
                                        @endif
                                    @else
                                        <span class="badge-soft green">{{ ucfirst($student->status) }}</span>
                                        @if ($student->activeEnrollment)
                                            <div class="text-muted">{{ $student->activeEnrollment->gradeLevel?->name }} {{ $student->activeEnrollment->section?->name }}</div>
                                        @endif
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if (! $student->trashed())
                                        @can('guardians.manage')
                                            <form method="POST" action="{{ route('guardians.students.destroy', [$guardian, $student]) }}" data-confirm="Unlink this guardian from the student?">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger">Unlink</button>
                                            </form>
                                        @endcan
                                    @else
                                        <span class="small text-muted">Historical link</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4"><x-empty-state icon="people">This guardian has no links to students in this school.</x-empty-state></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @can('guardians.manage')
            <div class="card">
                <div class="card-header"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i> Link another student</div>
                <div class="card-body">
                    @if ($availableStudents->isEmpty())
                        <p class="small text-muted mb-0">Every current student in this school is already linked to this guardian.</p>
                    @else
                        <form method="POST" action="{{ route('guardians.students.store', $guardian) }}" class="row g-3">
                            @csrf
                            <div class="col-md-6">
                                <label class="form-label" for="link-student">Student *</label>
                                <select id="link-student" name="student_id" class="form-select" required aria-label="Student">
                                    <option value="">Select a student</option>
                                    @foreach ($availableStudents as $student)
                                        <option value="{{ $student->id }}" @selected((string) old('student_id') === (string) $student->id)>{{ $student->student_number }} - {{ $student->fullName() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="link-relationship">Relationship *</label>
                                <input id="link-relationship" name="relationship" value="{{ old('relationship', 'guardian') }}" class="form-control" maxlength="40" required list="link-relationship-options" aria-label="Relationship">
                                <datalist id="link-relationship-options">
                                    @foreach (['father', 'mother', 'guardian', 'grandparent', 'sibling', 'relative', 'uncle', 'aunt', 'other'] as $relationship)
                                        <option value="{{ $relationship }}"></option>
                                    @endforeach
                                </datalist>
                            </div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_primary" value="1" id="link-is-primary" @checked(old('is_primary')) aria-label="Primary contact">
                                    <label class="form-check-label small" for="link-is-primary">Primary contact for this student</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_emergency" value="1" id="link-is-emergency" @checked(old('is_emergency')) aria-label="Emergency contact">
                                    <label class="form-check-label small" for="link-is-emergency">Emergency contact for this student</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-sm btn-primary"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i>Link student</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        @endcan
    </div>
</div>
@endsection
