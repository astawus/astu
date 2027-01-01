@extends('layouts.app')

@section('title', $student->fullName())
@section('header', $student->fullName())
@section('subtitle', $student->student_number.' · '.($student->activeEnrollment?->gradeLevel?->name ?? 'No active grade').' '.($student->activeEnrollment?->section?->name ?? ''))

@section('actions')
    @if (! $student->trashed())
        <a href="{{ route('students.registration-form', $student) }}" class="btn btn-sm btn-outline-secondary" target="_blank"><i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>Registration form</a>
        <a href="{{ route('students.id-card', $student) }}" class="btn btn-sm btn-outline-secondary" target="_blank"><i class="bi bi-person-vcard me-1" aria-hidden="true"></i>ID card</a>
        @can('results.view')
            <a href="{{ route('results.student', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Results</a>
        @endcan
        @can('students.merge')
            <a href="{{ route('students.duplicates', ['student_id' => $student->id]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-intersect me-1" aria-hidden="true"></i>Check duplicates</a>
        @endcan
        @can('students.edit')
            <a href="{{ route('students.edit', $student) }}" class="btn btn-sm btn-primary"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit</a>
        @endcan
    @endif
@endsection

@section('content')
@if ($student->trashed())
    <div class="alert alert-secondary d-flex gap-2 align-items-start" role="status">
        <i class="bi bi-archive fs-5" aria-hidden="true"></i>
        <div class="small">This student record is archived. Historical academic, guardianship and audit records remain available for review, but the record is read-only.</div>
    </div>
@endif
@if ($mergeHistory->isNotEmpty())
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-intersect me-1" aria-hidden="true"></i> Merged duplicate records</div>
        <div class="list-group list-group-flush">
            @foreach ($mergeHistory as $merge)
                <div class="list-group-item d-flex flex-wrap justify-content-between gap-2 small">
                    <div>
                        <span class="fw-semibold">{{ $merge->sourceStudent?->fullName() ?? 'Archived student' }}</span>
                        <code class="ms-1">{{ $merge->sourceStudent?->student_number }}</code>
                        @if ($merge->reason)
                            <div class="text-muted">{{ $merge->reason }}</div>
                        @endif
                    </div>
                    <div class="text-end text-muted">
                        {{ collect($merge->record_counts ?? [])->sum('moved') }} record(s) transferred &middot;
                        {{ $merge->merged_at?->format('d M Y H:i') }}
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-body text-center">
                @if ($student->photo_path)
                    <img src="{{ route('students.photo', $student) }}" alt="Photo of {{ $student->fullName() }}" class="rounded-circle mb-3 iems-photo-110">
                @else
                    <div class="avatar-circle mx-auto mb-3 iems-avatar-110">{{ strtoupper(substr($student->first_name, 0, 1)) }}</div>
                @endif
                <h5 class="mb-1">{{ $student->fullName() }}</h5>
                <div class="text-muted small mb-2">{{ $student->student_number }}</div>
                <span class="badge-soft {{ $student->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($student->status) }}</span>
                <hr>
                <div class="text-start small">
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Gender</span><span>{{ ucfirst($student->gender) }}</span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Date of birth</span><span>{{ $student->date_of_birth?->format('d M Y') ?? '—' }}</span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Age</span><span>{{ $student->age() ?? '—' }}</span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Admitted</span><span>{{ $student->admission_date?->format('d M Y') ?? '—' }}</span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Attendance</span><span>{{ $attendanceRate !== null ? $attendanceRate.'%' : '—' }}</span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Fee balance</span><span class="{{ $balance > 0 ? 'text-danger fw-semibold' : 'text-success' }}">{{ number_format((float) $balance, 2) }} ETB</span></div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-person-lines-fill me-1" aria-hidden="true"></i> Profile</span>
                @if ($student->user)
                    <span class="badge-soft green">Portal: {{ $student->user->username }}</span>
                @elseif (! $student->trashed() && auth()->user()->hasPermission('students.edit'))
                    <form method="POST" action="{{ route('students.account', $student) }}">@csrf<button class="btn btn-sm btn-outline-primary">Create student account</button></form>
                @endif
            </div>
            <div class="card-body">
                <div class="row g-3 small">
                    <div class="col-md-4"><div class="text-muted">Nationality</div><div>{{ $student->nationality ?? '—' }}</div></div>
                    <div class="col-md-4"><div class="text-muted">National ID</div><div>{{ $student->national_id ?? '—' }}</div></div>
                    <div class="col-md-4"><div class="text-muted">Registration number</div><div>{{ $student->displayRegistrationNumber() }}</div></div>
                    <div class="col-md-4"><div class="text-muted">Language</div><div>{{ $student->language ?? '—' }}</div></div>
                    <div class="col-md-8"><div class="text-muted">Address</div><div>{{ collect([$student->address, $student->city, $student->woreda, $student->zone, $student->region])->filter()->implode(', ') ?: '—' }}</div></div>
                    <div class="col-md-4"><div class="text-muted">Living with</div><div>{{ data_get($student->sociodemographic, 'living_with', '—') }}</div></div>
                    <div class="col-md-4"><div class="text-muted">Household size</div><div>{{ data_get($student->sociodemographic, 'household_size', '—') }}</div></div>
                    <div class="col-md-4"><div class="text-muted">Residence</div><div>{{ data_get($student->sociodemographic, 'residence_type', '—') }}</div></div>
                    <div class="col-md-4"><div class="text-muted">Support needs</div><div>{{ data_get($student->support_needs, 'notes', 'None recorded') }}</div></div>
                </div>
            </div>
        </div>
    </div>
</div>

<ul class="nav nav-tabs mb-4" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tab-guardians">Guardians</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-enrollments">Enrolments</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-results">Results</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-finance">Finance</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-lms">LMS</a></li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="tab-guardians">
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header"><i class="bi bi-telephone me-1" aria-hidden="true"></i> Linked guardians</div>
                    <div class="list-group list-group-flush">
                        @forelse ($guardians as $guardian)
                            <div class="list-group-item">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <div>
                                        <div class="fw-semibold">
                                            {{ $guardian->full_name }}
                                            @if ($guardian->pivot->is_primary)<span class="badge-soft blue ms-1">Primary</span>@endif
                                            @if ($guardian->isVerified())<span class="badge-soft green ms-1">Phone verified</span>@else<span class="badge-soft amber ms-1">Unverified</span>@endif
                                        </div>
                                        <small class="text-muted">{{ ucfirst($guardian->pivot->relationship ?? 'guardian') }} · {{ $guardian->phone }}{{ $guardian->email ? ' · '.$guardian->email : '' }}</small>
                                        <div class="small mt-1">
                                            @if ($guardian->user)
                                                <span class="badge-soft green">Parent portal: {{ $guardian->user->username }}</span>
                                            @else
                                                <span class="badge-soft gray">No portal account</span>
                                            @endif
                                        </div>
                                    </div>
                                    @if (! $student->trashed())
                                        @can('guardians.manage')
                                            <div class="d-flex flex-wrap gap-1 align-items-start">
                                                @unless ($guardian->isVerified())
                                                    <form method="POST" action="{{ route('students.guardians.verify', [$student, $guardian]) }}">@csrf<button class="btn btn-sm btn-outline-success">Verify phone</button></form>
                                                @endunless
                                                @unless ($guardian->user)
                                                    <form method="POST" action="{{ route('students.guardians.account', [$student, $guardian]) }}">@csrf<button class="btn btn-sm btn-outline-primary">Create account</button></form>
                                                @endunless
                                                <form method="POST" action="{{ route('students.guardians.destroy', [$student, $guardian]) }}" data-confirm="Unlink this guardian from the student?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Unlink</button></form>
                                            </div>
                                        @endcan
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="list-group-item"><x-empty-state icon="telephone-x">No guardian linked. Automatic absence SMS cannot be sent.</x-empty-state></div>
                        @endforelse
                    </div>
                </div>
            </div>

            @if (! $student->trashed())
                @can('guardians.manage')
                <div class="col-lg-5">
                    <div class="card">
                        <div class="card-header"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Link another guardian</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('students.guardians.store', $student) }}" class="row g-2">
                                @csrf
                                <div class="col-12"><label class="form-label">Full name</label><input name="full_name" class="form-control form-control-sm" required aria-label="Full name"></div>
                                <div class="col-6"><label class="form-label">Phone</label><input name="phone" class="form-control form-control-sm" required aria-label="Phone"></div>
                                <div class="col-6"><label class="form-label">Relationship</label><input name="relationship" class="form-control form-control-sm" placeholder="mother, uncle…" required aria-label="Relationship"></div>
                                <div class="col-6"><label class="form-label">Alternate phone</label><input name="alt_phone" class="form-control form-control-sm" aria-label="Alternate phone"></div>
                                <div class="col-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control form-control-sm" aria-label="Email"></div>
                                <div class="col-12"><label class="form-label">Address</label><input name="address" class="form-control form-control-sm" aria-label="Address"></div>
                                <div class="col-12">
                                    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_primary" value="1" id="newPrimary"><label class="form-check-label small" for="newPrimary">Make primary contact</label></div>
                                    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_emergency" value="1" id="newEmergency"><label class="form-check-label small" for="newEmergency">Emergency contact</label></div>
                                    <div class="form-check"><input class="form-check-input" type="checkbox" name="verified" value="1" id="newVerified"><label class="form-check-label small" for="newVerified">Phone verified (enables absence SMS)</label></div>
                                </div>
                                <div class="col-12"><button class="btn btn-sm btn-primary">Link guardian</button></div>
                            </form>
                        </div>
                    </div>
                </div>
                @endcan
            @endif
        </div>
    </div>

    <div class="tab-pane fade" id="tab-enrollments">
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Enrolment history</div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead><tr><th scope="col">Year</th><th scope="col">Grade</th><th scope="col">Section</th><th scope="col">Enrolled</th><th scope="col">Status</th></tr></thead>
                            <tbody>
                                @forelse ($student->enrollments as $enrollment)
                                    <tr>
                                        <td>{{ $enrollment->academicYear?->name }}</td>
                                        <td>{{ $enrollment->gradeLevel?->name }}</td>
                                        <td>{{ $enrollment->section?->name ?? '—' }}</td>
                                        <td>{{ $enrollment->enrolled_on?->format('d M Y') }}</td>
                                        <td><span class="badge-soft {{ $enrollment->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($enrollment->status) }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5"><x-empty-state icon="diagram-3">No enrolments recorded.</x-empty-state></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @if (! $student->trashed())
                @can('students.edit')
                <div class="col-lg-5">
                    <div class="card">
                        <div class="card-header"><i class="bi bi-arrow-up-right-circle me-1" aria-hidden="true"></i> New enrolment</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('students.enrollment.store', $student) }}" class="row g-2">
                                @csrf
                                <div class="col-12">
                                    <label class="form-label">Academic year</label>
                                    <select name="academic_year_id" class="form-select form-select-sm" required aria-label="Academic year">
                                        @foreach ($years as $year)
                                            <option value="{{ $year->id }}">{{ $year->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Grade</label>
                                    <select name="grade_level_id" class="form-select form-select-sm" required aria-label="Grade">
                                        @foreach ($grades as $grade)
                                            <option value="{{ $grade->id }}">{{ $grade->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Section</label>
                                    <select name="section_id" class="form-select form-select-sm" aria-label="Section">
                                        <option value="">Unassigned</option>
                                        @foreach ($grades as $grade)
                                            @foreach ($grade->sections as $section)
                                                <option value="{{ $section->id }}">{{ $grade->name }} {{ $section->name }}</option>
                                            @endforeach
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6"><label class="form-label">Enrolled on</label><input type="date" name="enrolled_on" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required aria-label="Enrolled on"></div>
                                <div class="col-6"><label class="form-label">Category</label><input name="admission_category" value="regular" class="form-control form-control-sm" aria-label="Category"></div>
                                <div class="col-12"><label class="form-label">Transfer note</label><textarea name="transfer_note" rows="2" class="form-control form-control-sm" aria-label="Transfer note"></textarea></div>
                                @if (in_array($student->status, ['transferred', 'archived'], true))
                                    <div class="col-12">
                                        <label class="form-label">Re-admission reason</label>
                                        <textarea name="re_admission_reason" rows="2" class="form-control form-control-sm" aria-label="Re-admission reason"></textarea>
                                        <div class="form-text">This student is {{ $student->status }}; recording an enrolment will mark them active again and log the re-admission.</div>
                                    </div>
                                @endif
                                <div class="col-12"><button class="btn btn-sm btn-primary">Record enrolment</button></div>
                                <div class="col-12"><div class="form-text">The current active enrolment is closed automatically.</div></div>
                            </form>
                        </div>
                    </div>
                </div>
                @endcan
            @endif

            @if (! $student->trashed())
                @can('students.edit')
                @if ($student->status === 'active' && $student->activeEnrollment)
                    <div class="col-lg-5">
                        <div class="card border-warning">
                            <div class="card-header"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i> Transfer student</div>
                            <div class="card-body">
                                <form method="POST" action="{{ route('students.transfer', $student) }}" class="row g-2" data-confirm="Record this transfer and close the active enrolment?">
                                    @csrf
                                    <div class="col-12">
                                        <label class="form-label">Transfer date</label>
                                        <input type="date" name="transfer_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="form-control form-control-sm" required aria-label="Transfer date">
                                    </div>
                                    @if ($otherSchools->isNotEmpty())
                                        <div class="col-12">
                                            <label class="form-label">Destination IEMS school</label>
                                            <select name="to_school_id" class="form-select form-select-sm" aria-label="Destination IEMS school">
                                                <option value="">Another school (enter name below)</option>
                                                @foreach ($otherSchools as $otherSchool)
                                                    <option value="{{ $otherSchool->id }}">{{ $otherSchool->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                    <div class="col-12">
                                        <label class="form-label">Destination school name</label>
                                        <input name="destination_school" class="form-control form-control-sm" placeholder="Name of the receiving school" aria-label="Destination school name">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Reason</label>
                                        <textarea name="reason" rows="2" class="form-control form-control-sm" required aria-label="Transfer reason"></textarea>
                                    </div>
                                    <div class="col-12"><button class="btn btn-sm btn-warning">Record transfer</button></div>
                                    <div class="col-12"><div class="form-text">The active enrolment is closed with status transferred, the portal account is suspended, and history is preserved.</div></div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endif
                @endcan
            @endif

            <div class="col-12">
                <div class="card">
                    <div class="card-header"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i> Transfer history</div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead><tr><th scope="col">Date</th><th scope="col">From</th><th scope="col">Destination</th><th scope="col">Reason</th><th scope="col">Recorded by</th></tr></thead>
                            <tbody>
                                @forelse ($student->transfers as $transfer)
                                    <tr>
                                        <td>{{ $transfer->transfer_date?->format('d M Y') }}</td>
                                        <td>{{ $transfer->fromSchool?->name ?? '—' }}</td>
                                        <td>{{ $transfer->destinationLabel() }}</td>
                                        <td>{{ $transfer->reason ?: '—' }}</td>
                                        <td>{{ $transfer->creator?->name ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5"><x-empty-state icon="box-arrow-right">No transfer records.</x-empty-state></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="card">
                    <div class="card-header"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Re-admission history</div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead><tr><th scope="col">Re-admitted on</th><th scope="col">Previous status</th><th scope="col">Academic year</th><th scope="col">Grade / section</th><th scope="col">Reason</th></tr></thead>
                            <tbody>
                                @forelse ($student->readmissions as $readmission)
                                    <tr>
                                        <td>{{ $readmission->readmitted_on?->format('d M Y') }}</td>
                                        <td>{{ ucfirst($readmission->previous_status) }}</td>
                                        <td>{{ $readmission->academicYear?->name ?? '—' }}</td>
                                        <td>{{ $readmission->gradeLevel?->name ?? '—' }}{{ $readmission->section?->name ? ' '.$readmission->section->name : '' }}</td>
                                        <td>{{ $readmission->reason ?: '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5"><x-empty-state icon="arrow-counterclockwise">No re-admission records.</x-empty-state></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-results">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i> Published marks</span>
                @can('results.view')
                    <a href="{{ route('results.student', $student) }}" class="btn btn-sm btn-outline-secondary">Full results</a>
                @endcan
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th scope="col">Date</th><th scope="col">Subject</th><th scope="col">Exam</th><th scope="col" class="text-end">Marks</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @forelse ($marks->sortByDesc(fn ($mark) => $mark->exam?->exam_date) as $mark)
                            <tr>
                                <td>{{ $mark->exam?->exam_date?->format('d M Y') ?? '—' }}</td>
                                <td>{{ $mark->exam?->subject?->name }}</td>
                                <td>{{ $mark->exam?->title }}</td>
                                <td class="text-end">
                                    @if ($mark->is_absent)
                                        —
                                    @else
                                        <strong>{{ (float) $mark->marks_obtained }}</strong> <span class="text-muted">/ {{ (float) $mark->exam?->max_marks }}</span>
                                    @endif
                                </td>
                                <td>@if ($mark->is_absent)<span class="badge-soft red">Absent</span>@else<span class="badge-soft green">Recorded</span>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty-state icon="clipboard-x">No published marks yet.</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-finance">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-receipt me-1" aria-hidden="true"></i> Invoices</span>
                <span class="badge-soft {{ $balance > 0 ? 'red' : 'green' }}">Balance {{ number_format((float) $balance, 2) }} ETB</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th scope="col">Invoice</th><th scope="col">Description</th><th scope="col" class="text-end">Amount</th><th scope="col" class="text-end">Paid</th><th scope="col" class="text-end">Balance</th><th scope="col">Status</th><th scope="col"></th></tr></thead>
                    <tbody>
                        @forelse ($invoices as $invoice)
                            <tr>
                                <td><code>{{ $invoice->invoice_number }}</code></td>
                                <td>{{ $invoice->description }}</td>
                                <td class="text-end">{{ number_format((float) $invoice->amount, 2) }}</td>
                                <td class="text-end">{{ number_format((float) $invoice->amount_paid, 2) }}</td>
                                <td class="text-end">{{ number_format((float) $invoice->balance, 2) }}</td>
                                <td><span class="badge-soft {{ $invoice->status === 'paid' ? 'green' : ($invoice->status === 'partial' ? 'amber' : 'red') }}">{{ ucfirst($invoice->status) }}</span></td>
                                <td class="text-end">@can('finance.view')<a href="{{ route('finance.invoices.show', $invoice) }}" class="btn btn-sm btn-outline-primary">Open</a>@endcan</td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><x-empty-state icon="receipt">No invoices issued.</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-lms">
        <div class="card">
            <div class="card-header"><i class="bi bi-collection-play me-1" aria-hidden="true"></i> Course enrolments</div>
            <div class="list-group list-group-flush">
                @forelse ($courseEnrollments as $enrollment)
                    <div class="list-group-item d-flex justify-content-between">
                        <div>
                            <div class="fw-semibold">{{ $enrollment->course?->title }}</div>
                            <small class="text-muted">{{ $enrollment->course?->code }} · {{ $enrollment->enrolled_at?->format('d M Y') }}</small>
                        </div>
                        <span class="badge-soft {{ $enrollment->status === 'completed' ? 'green' : 'blue' }}">{{ ucfirst($enrollment->status) }}</span>
                    </div>
                @empty
                    <div class="list-group-item"><x-empty-state icon="collection">Not enrolled in any course.</x-empty-state></div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
