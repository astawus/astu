@extends('layouts.app')

@section('title', 'Duplicate student review')
@section('header', 'Duplicate student review')
@section('subtitle', 'Identity matching and controlled record merging for the master student database.')

@section('actions')
    <a href="{{ route('students.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to students</a>
    @if ($focusStudent)
        <a href="{{ route('students.show', $focusStudent) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person me-1" aria-hidden="true"></i>{{ $focusStudent->fullName() }}</a>
    @endif
@endsection

@section('content')
<div class="alert alert-info d-flex gap-2 align-items-start" role="status">
    <i class="bi bi-shield-check fs-5" aria-hidden="true"></i>
    <div class="small">
        Candidate duplicate pairs are found by matching name and date of birth, national ID, registration number and guardian contact details.
        Merging is a controlled, audited action: records from the duplicate are transferred to the surviving master record where possible,
        conflicting records are preserved on the archived duplicate, and the duplicate student ID is retired.
    </div>
</div>

@if ($focusStudent)
    <div class="mb-3">
        <span class="badge-soft blue">Showing candidates for {{ $focusStudent->fullName() }} ({{ $focusStudent->student_number }})</span>
        <a href="{{ route('students.duplicates') }}" class="btn btn-sm btn-outline-secondary ms-2">Show all school candidates</a>
    </div>
@endif

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-people me-1" aria-hidden="true"></i> Candidate duplicate pairs</span>
        <span class="badge-soft blue">{{ count($pairs) }} pair(s)</span>
    </div>
    <div class="card-body">
        @forelse ($pairs as $pair)
            @php($first = $pair['students'][0])
            @php($second = $pair['students'][1])
            <div class="border rounded p-3 mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <div class="fw-semibold">{{ $first->fullName() }} <span class="text-muted fw-normal">&amp;</span> {{ $second->fullName() }}</div>
                        <div class="d-flex flex-wrap gap-1 mt-1">
                            @foreach ($pair['signals'] ?: $pair['reasons'] as $reason)
                                <span class="badge-soft amber">{{ $reason }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="row g-3">
                    @foreach ($pair['students'] as $candidate)
                        <div class="col-md-6">
                            <div class="border rounded p-3 h-100">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div class="fw-semibold">{{ $candidate->fullName() }}</div>
                                    <span class="badge-soft {{ $candidate->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($candidate->status) }}</span>
                                </div>
                                <div class="small text-muted mb-2">{{ $candidate->student_number }} @if ($candidate->registration_number) &middot; Reg. {{ $candidate->registration_number }} @endif</div>
                                <div class="small">
                                    <div>Gender: {{ ucfirst($candidate->gender) }}</div>
                                    <div>Date of birth: {{ $candidate->date_of_birth?->format('d M Y') ?? 'Not recorded' }}</div>
                                    <div>Grade / section: {{ $candidate->activeEnrollment?->gradeLevel?->name ?? 'No active grade' }} {{ $candidate->activeEnrollment?->section?->name }}</div>
                                    <div>National ID: {{ $candidate->national_id ?: 'Not recorded' }}</div>
                                    <div>Guardian phone: {{ $candidate->primaryGuardian()?->phone ?? 'Not recorded' }}</div>
                                </div>
                                <div class="d-flex flex-wrap gap-2 mt-3">
                                    <a href="{{ route('students.show', $candidate) }}" class="btn btn-sm btn-outline-secondary">Open profile</a>
                                    <a href="{{ route('students.merge.preview', ['source_student_id' => $candidate->id, 'target_student_id' => ($candidate->id === $first->id ? $second->id : $first->id)]) }}" class="btn btn-sm btn-outline-primary">
                                        Keep the other record, merge this one
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <x-empty-state icon="people">No duplicate student candidates were found for this school.</x-empty-state>
        @endforelse
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-clock-history me-1" aria-hidden="true"></i> Recent merges</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Archived duplicate</th>
                    <th scope="col">Surviving record</th>
                    <th scope="col">Records transferred</th>
                    <th scope="col">Preserved conflicts</th>
                    <th scope="col">Merged by</th>
                    <th scope="col">Merged at</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recentMerges as $merge)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $merge->sourceStudent?->fullName() ?? 'Archived student' }}</div>
                            <code>{{ $merge->sourceStudent?->student_number }}</code>
                        </td>
                        <td>
                            <a href="{{ route('students.show', $merge->target_student_id) }}" class="fw-semibold text-decoration-none">{{ $merge->targetStudent?->fullName() ?? 'Student' }}</a>
                            <div><code>{{ $merge->targetStudent?->student_number }}</code></div>
                        </td>
                        <td>{{ collect($merge->record_counts ?? [])->sum('moved') }}</td>
                        <td>{{ collect($merge->record_counts ?? [])->sum('preserved_conflicts') }}</td>
                        <td>{{ $merge->mergedBy?->name ?? 'System' }}</td>
                        <td>{{ $merge->merged_at?->format('d M Y H:i') }}</td>
                    </tr>
                    @if ($merge->reason)
                        <tr>
                            <td colspan="6" class="small text-muted pt-0">Reason: {{ $merge->reason }}</td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="6"><x-empty-state icon="clock-history">No student merges have been recorded.</x-empty-state></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
