@extends('layouts.app')

@section('title', 'Preview student merge')
@section('header', 'Preview student merge')
@section('subtitle', 'Review both master records and the controlled transfer plan before confirming.')

@section('actions')
    <a href="{{ route('students.duplicates', ['student_id' => $source->id]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to duplicate review</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0 small">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="alert alert-warning" role="alert">
    <div class="fw-semibold mb-1">Merging is irreversible through the normal interface.</div>
    <div class="small">
        The duplicate record <strong>{{ $source->fullName() }} ({{ $source->student_number }})</strong> will be archived and retired.
        Its non-conflicting records will be transferred to the surviving record <strong>{{ $target->fullName() }} ({{ $target->student_number }})</strong>.
        Conflicting records are never deleted: they remain attached to the archived duplicate. A full snapshot and audit trail are stored.
    </div>
</div>

@if (count($summary['signals']) > 0)
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-fingerprint me-1" aria-hidden="true"></i> Matched identity signals</div>
        <div class="card-body d-flex flex-wrap gap-2">
            @foreach ($summary['signals'] as $signal)
                <span class="badge-soft amber">{{ $signal }}</span>
            @endforeach
        </div>
    </div>
@else
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
        No automatic duplicate signals match these two records. Proceed only if you have independently verified that they are the same student.
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="card h-100 border-danger">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i> Duplicate to archive (source)</span>
                <span class="badge-soft red">{{ $source->student_number }}</span>
            </div>
            <div class="card-body small">
                <div class="fw-semibold fs-6">{{ $source->fullName() }}</div>
                <div>Registration number: {{ $source->displayRegistrationNumber() }}</div>
                <div>Gender: {{ ucfirst($source->gender) }}</div>
                <div>Date of birth: {{ $source->date_of_birth?->format('d M Y') ?? 'Not recorded' }}</div>
                <div>National ID: {{ $source->national_id ?: 'Not recorded' }}</div>
                <div>Status: {{ ucfirst($source->status) }}</div>
                <div>Grade / section: {{ $source->activeEnrollment?->gradeLevel?->name ?? 'No active grade' }} {{ $source->activeEnrollment?->section?->name }}</div>
                <div>Guardians: {{ $source->guardians->count() }}</div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100 border-success">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-shield-check me-1" aria-hidden="true"></i> Surviving master record (target)</span>
                <span class="badge-soft green">{{ $target->student_number }}</span>
            </div>
            <div class="card-body small">
                <div class="fw-semibold fs-6">{{ $target->fullName() }}</div>
                <div>Registration number: {{ $target->displayRegistrationNumber() }}</div>
                <div>Gender: {{ ucfirst($target->gender) }}</div>
                <div>Date of birth: {{ $target->date_of_birth?->format('d M Y') ?? 'Not recorded' }}</div>
                <div>National ID: {{ $target->national_id ?: 'Not recorded' }}</div>
                <div>Status: {{ ucfirst($target->status) }}</div>
                <div>Grade / section: {{ $target->activeEnrollment?->gradeLevel?->name ?? 'No active grade' }} {{ $target->activeEnrollment?->section?->name }}</div>
                <div>Guardians: {{ $target->guardians->count() }}</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i> Related record transfer plan</span>
                <span class="badge-soft blue">{{ $summary['totals']['move'] }} transfer(s), {{ $summary['totals']['conflicts'] }} conflict(s)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Record type</th>
                            <th scope="col" class="text-end">On duplicate</th>
                            <th scope="col" class="text-end">Will transfer</th>
                            <th scope="col" class="text-end">Preserved conflicts</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($summary['rows'] as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                <td class="text-end">{{ $row['total'] }}</td>
                                <td class="text-end">{{ $row['move'] }}</td>
                                <td class="text-end">
                                    @if ($row['conflicts'] > 0)
                                        <span class="badge-soft amber">{{ $row['conflicts'] }}</span>
                                    @else
                                        0
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted small">No related academic, attendance, examination, LMS or finance records are attached to the duplicate.</td></tr>
                        @endforelse
                        @if ($summary['guardians']['total'] > 0)
                            <tr>
                                <td>Guardian links</td>
                                <td class="text-end">{{ $summary['guardians']['total'] }}</td>
                                <td class="text-end">{{ $summary['guardians']['attach'] }}</td>
                                <td class="text-end">{{ $summary['guardians']['merge_links'] }} link(s) merged</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
            <div class="card-body small text-muted">
                Unique or same-year conflicts keep the existing surviving record and leave the duplicate record on the archived source so no historical data is deleted.
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-person-lines-fill me-1" aria-hidden="true"></i> Duplicate profile details copied into blank target fields</div>
            <div class="list-group list-group-flush">
                @forelse ($summary['profile_fill'] as $fill)
                    <div class="list-group-item d-flex justify-content-between gap-3 small">
                        <span class="text-muted">{{ $fill['label'] }}</span>
                        <span class="text-end fw-semibold">{{ $fill['value'] }}</span>
                    </div>
                @empty
                    <div class="list-group-item small text-muted">The surviving record already has all profile fields populated; no profile fields will be copied.</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-person-badge me-1" aria-hidden="true"></i> Portal account plan</div>
            <div class="card-body small">
                <div class="mb-2">
                    Source account:
                    @if ($summary['portal']['source_username'])
                        <code>{{ $summary['portal']['source_username'] }}</code>
                    @else
                        <span class="text-muted">None</span>
                    @endif
                </div>
                <div class="mb-2">
                    Target account:
                    @if ($summary['portal']['target_username'])
                        <code>{{ $summary['portal']['target_username'] }}</code>
                    @else
                        <span class="text-muted">None</span>
                    @endif
                </div>
                <div class="text-muted">{{ $summary['portal']['message'] }}</div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Confirm controlled merge</div>
            <div class="card-body">
                <form method="POST" action="{{ route('students.merge') }}">
                    @csrf
                    <input type="hidden" name="source_student_id" value="{{ $source->id }}">
                    <input type="hidden" name="target_student_id" value="{{ $target->id }}">
                    <div class="mb-3">
                        <label class="form-label" for="mergeReason">Reason / verification note</label>
                        <textarea name="reason" id="mergeReason" rows="3" maxlength="500" class="form-control" placeholder="Describe how the duplicate was verified (for example admission retry, spelling variant, guardian confirmation).">{{ old('reason') }}</textarea>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="confirm_merge" value="1" id="confirmMerge" @checked(old('confirm_merge')) required>
                        <label class="form-check-label small" for="confirmMerge">
                            I have verified that both records belong to the same student and confirm this merge. The duplicate record will be archived and this action will be audited.
                        </label>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-danger flex-grow-1"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Merge duplicate into surviving record</button>
                        <a href="{{ route('students.duplicates', ['student_id' => $source->id]) }}" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
