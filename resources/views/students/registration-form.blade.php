@extends('layouts.app')

@section('title', 'Registration form')
@section('header', 'Student registration form')
@section('subtitle', $student->fullName().' — '.$student->student_number)

@section('actions')
    <button class="btn btn-sm btn-primary" data-print><i class="bi bi-printer me-1" aria-hidden="true"></i>Print</button>
    <a href="{{ route('students.show', $student) }}" class="btn btn-sm btn-outline-secondary">Back</a>
@endsection

@section('content')
@php
    $enrollment = $student->activeEnrollment;
    $primaryGuardian = $student->primaryGuardian();
@endphp
<div class="mx-auto iems-maxw-980">
    <div class="card mb-4">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center gap-3 border-bottom pb-3 mb-3">
                @if ($student->school?->logo_path)
                    <img class="iems-id-logo-44" src="{{ asset('storage/'.$student->school->logo_path) }}" alt="School logo">
                @else
                    <div class="sidebar-brand p-0 border-0"><div class="logo">IE</div></div>
                @endif
                <div class="flex-grow-1">
                    <h4 class="mb-1">{{ $student->school?->name }}</h4>
                    <div class="text-muted small">
                        {{ collect([$student->school?->address, $student->school?->city, $student->school?->telephone])->filter()->implode(' · ') }}
                    </div>
                </div>
                <div class="text-end">
                    <div class="fw-semibold">Student Registration Form</div>
                    <div class="text-muted small">Printed {{ now()->format('d M Y') }}</div>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-3 text-center">
                    @if ($student->photo_path)
                        <img src="{{ route('students.photo', $student) }}" alt="Photo of {{ $student->fullName() }}" class="img-thumbnail iems-reg-photo">
                    @else
                        <div class="border rounded d-grid place-items-center text-muted iems-reg-photo">
                            <span>No photograph</span>
                        </div>
                    @endif
                </div>
                <div class="col-md-9">
                    <h5 class="mb-2">{{ $student->fullName() }}</h5>
                    <div class="row g-2 small">
                        <div class="col-sm-6"><span class="text-muted">Student ID:</span> <strong>{{ $student->student_number }}</strong></div>
                        <div class="col-sm-6"><span class="text-muted">Registration no.:</span> <strong>{{ $student->displayRegistrationNumber() }}</strong></div>
                        <div class="col-sm-6"><span class="text-muted">Status:</span> <span class="badge-soft {{ $student->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($student->status) }}</span></div>
                        <div class="col-sm-6"><span class="text-muted">Gender:</span> {{ ucfirst($student->gender) }}</div>
                        <div class="col-sm-6"><span class="text-muted">Date of birth / age:</span> {{ $student->date_of_birth?->format('d M Y') ?? '—' }} ({{ $student->age() ?? '—' }})</div>
                    </div>
                </div>
            </div>

            <h6 class="border-bottom pb-1 mb-2">A. Personal identification</h6>
            <div class="row g-2 small mb-3">
                <div class="col-md-4"><span class="text-muted">First name:</span> {{ $student->first_name }}</div>
                <div class="col-md-4"><span class="text-muted">Middle name:</span> {{ $student->middle_name ?: '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Last name:</span> {{ $student->last_name }}</div>
                <div class="col-md-4"><span class="text-muted">Nationality:</span> {{ $student->nationality ?: '—' }}</div>
                <div class="col-md-4"><span class="text-muted">National ID:</span> {{ $student->national_id ?: '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Preferred language:</span> {{ $student->language ?: '—' }}</div>
                <div class="col-12"><span class="text-muted">Address:</span> {{ collect([$student->address, $student->city, $student->woreda, $student->zone, $student->region])->filter()->implode(', ') ?: '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Region:</span> {{ $student->region ?: '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Zone:</span> {{ $student->zone ?: '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Woreda:</span> {{ $student->woreda ?: '—' }}</div>
                <div class="col-md-4"><span class="text-muted">City / locality:</span> {{ $student->city ?: '—' }}</div>
            </div>

            <h6 class="border-bottom pb-1 mb-2">B. Sociodemographic information</h6>
            <div class="row g-2 small mb-3">
                <div class="col-md-4"><span class="text-muted">Living with:</span> {{ data_get($student->sociodemographic, 'living_with', '—') }}</div>
                <div class="col-md-4"><span class="text-muted">Household size:</span> {{ data_get($student->sociodemographic, 'household_size', '—') }}</div>
                <div class="col-md-4"><span class="text-muted">Residence type:</span> {{ data_get($student->sociodemographic, 'residence_type', '—') }}</div>
                <div class="col-12"><span class="text-muted">Support requirements:</span> {{ data_get($student->support_needs, 'notes', 'None recorded') }}</div>
            </div>

            <h6 class="border-bottom pb-1 mb-2">C. Parent and guardian information</h6>
            <div class="table-responsive mb-3">
                <table class="table table-sm table-bordered small mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Full name</th>
                            <th scope="col">Relationship</th>
                            <th scope="col">Primary / emergency</th>
                            <th scope="col">Phone</th>
                            <th scope="col">Email</th>
                            <th scope="col">Address</th>
                            <th scope="col">Preferred channel</th>
                            <th scope="col">Verified</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($student->guardians as $guardian)
                            <tr>
                                <td>{{ $guardian->full_name }}</td>
                                <td>{{ ucfirst($guardian->pivot->relationship ?? 'guardian') }}</td>
                                <td>
                                    @if ($guardian->pivot->is_primary)<span class="badge-soft blue">Primary</span>@endif
                                    @if ($guardian->pivot->is_emergency)<span class="badge-soft amber">Emergency</span>@endif
                                </td>
                                <td>{{ $guardian->phone }}{{ $guardian->alt_phone ? ' / '.$guardian->alt_phone : '' }}</td>
                                <td>{{ $guardian->email ?: '—' }}</td>
                                <td>{{ $guardian->address ?: '—' }}</td>
                                <td>{{ ucfirst($guardian->preferred_channel ?? 'sms') }}</td>
                                <td>{{ $guardian->isVerified() ? 'Yes' : 'No' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted">No guardian recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="small text-muted mb-3">
                Primary contact: {{ $primaryGuardian?->full_name ?? '—' }}{{ $primaryGuardian?->phone ? ' ('.$primaryGuardian->phone.')' : '' }}
            </div>

            <h6 class="border-bottom pb-1 mb-2">D. Academic information</h6>
            <div class="row g-2 small mb-4">
                <div class="col-md-4"><span class="text-muted">School:</span> {{ $student->school?->name }}</div>
                <div class="col-md-4"><span class="text-muted">Admission date:</span> {{ $student->admission_date?->format('d M Y') ?? '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Academic year:</span> {{ $enrollment?->academicYear?->name ?? '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Grade:</span> {{ $enrollment?->gradeLevel?->name ?? '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Section:</span> {{ $enrollment?->section?->name ?? '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Roll number:</span> {{ $enrollment?->roll_number ?? '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Previous school:</span> {{ $enrollment?->previous_school ?? '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Previous grade:</span> {{ $enrollment?->previous_grade ?? '—' }}</div>
                <div class="col-md-4"><span class="text-muted">Admission category:</span> {{ ucfirst($enrollment?->admission_category ?? '—') }}</div>
                <div class="col-md-4"><span class="text-muted">Transfer status:</span> {{ ucfirst($student->status) }}</div>
                <div class="col-md-4"><span class="text-muted">Enrolment status:</span> {{ ucfirst($enrollment?->status ?? 'none') }}</div>
                <div class="col-md-4"><span class="text-muted">Enrolled on:</span> {{ $enrollment?->enrolled_on?->format('d M Y') ?? '—' }}</div>
            </div>

            <h6 class="border-bottom pb-1 mb-2">Enrolment history</h6>
            <div class="table-responsive mb-4">
                <table class="table table-sm table-bordered small mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Academic year</th>
                            <th scope="col">Grade</th>
                            <th scope="col">Section</th>
                            <th scope="col">Enrolled on</th>
                            <th scope="col">Left on</th>
                            <th scope="col">Status</th>
                            <th scope="col">Category</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($student->enrollments as $item)
                            <tr>
                                <td>{{ $item->academicYear?->name ?? '—' }}</td>
                                <td>{{ $item->gradeLevel?->name ?? '—' }}</td>
                                <td>{{ $item->section?->name ?? '—' }}</td>
                                <td>{{ $item->enrolled_on?->format('d M Y') ?? '—' }}</td>
                                <td>{{ $item->left_on?->format('d M Y') ?? '—' }}</td>
                                <td>{{ ucfirst($item->status) }}</td>
                                <td>{{ ucfirst($item->admission_category) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted">No enrolments recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="row g-4 small pt-3 border-top">
                <div class="col-md-4">
                    <div class="text-muted mb-4">Registrar / authorised officer</div>
                    <div class="border-bottom">&nbsp;</div>
                    <div class="text-muted mt-1">Signature and date</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted mb-4">Parent / guardian</div>
                    <div class="border-bottom">&nbsp;</div>
                    <div class="text-muted mt-1">Signature and date</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted mb-4">School stamp</div>
                    <div class="border-bottom">&nbsp;</div>
                    <div class="text-muted mt-1">Official stamp</div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
