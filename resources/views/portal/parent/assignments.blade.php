@extends('layouts.app')

@section('title', 'Assignments · '.$student->fullName())
@section('header', $student->fullName().' — assignments')
@section('subtitle', 'Published course assignments, due dates and submission completion.')

@section('actions')
    <a href="{{ route('portal.parent.show', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Overview</a>
    <a href="{{ route('portal.parent.learning', $student) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-graph-up-arrow me-1" aria-hidden="true"></i>Learning engagement</a>
@endsection

@section('content')
@include('portal.parent._nav', ['student' => $student])

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-journal-text" aria-hidden="true"></i></div><div><div class="stat-value">{{ $assignmentSummary['total'] }}</div><div class="stat-label">Published assignments</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $assignmentSummary['submitted'] }}</div><div class="stat-label">Submitted</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-award" aria-hidden="true"></i></div><div><div class="stat-value">{{ $assignmentSummary['graded'] }}</div><div class="stat-label">Graded</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon {{ $assignmentSummary['overdue'] > 0 ? 'red' : 'green' }}"><i class="bi bi-exclamation-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $assignmentSummary['overdue'] }}</div><div class="stat-label">Overdue — not submitted</div></div></div></div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-journal-text me-1" aria-hidden="true"></i> Assignment completion</span>
        <span class="badge-soft blue">{{ $assignmentSummary['completion_rate'] !== null ? number_format($assignmentSummary['completion_rate'], 1).'% submitted' : 'No assignments' }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Assignment</th>
                    <th scope="col">Course</th>
                    <th scope="col">Due</th>
                    <th scope="col">Status</th>
                    <th scope="col">Submitted</th>
                    <th scope="col" class="text-end">Marks</th>
                    <th scope="col">Feedback</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($assignmentSummary['rows'] as $row)
                    @php($assignment = $row['assignment'])
                    @php($submission = $row['submission'])
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $assignment->title }}</div>
                            @if ($assignment->description)
                                <div class="small text-muted">{{ \Illuminate\Support\Str::limit($assignment->description, 90) }}</div>
                            @endif
                        </td>
                        <td class="small">{{ $assignment->course?->title ?? '—' }}</td>
                        <td class="small text-nowrap">{{ $assignment->due_at?->format('d M Y H:i') ?? 'No due date' }}</td>
                        <td><span class="badge-soft {{ ['graded' => 'green', 'submitted' => 'blue', 'late' => 'amber', 'overdue' => 'red', 'not_submitted' => 'gray'][$row['status']] ?? 'gray' }}">{{ $row['status_label'] }}</span></td>
                        <td class="small text-nowrap">{{ $submission?->submitted_at?->format('d M Y H:i') ?? '—' }}</td>
                        <td class="text-end small">
                            @if ($submission?->status === 'graded' && $submission->marks_obtained !== null)
                                <span class="fw-semibold">{{ number_format((float) $submission->marks_obtained, 2) }}</span> / {{ number_format((float) $assignment->max_marks, 2) }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="small text-muted">{{ $submission?->feedback ? \Illuminate\Support\Str::limit($submission->feedback, 80) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-journal-x" aria-hidden="true"></i>No published assignments for the child's enrolled courses yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<p class="small text-muted mt-3 mb-0">Submission status comes from the child's LMS course activity. Marks and feedback appear after the teacher grades a submission.</p>
@endsection
