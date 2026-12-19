@extends('layouts.app')

@section('title', 'School dashboard')
@section('header', $school->name)
@section('subtitle', $year ? 'Current academic year: '.$year->name : 'No academic year is currently active.')

@section('actions')
    @can('attendance.mark')
        <a href="{{ route('attendance.mark') }}" class="btn btn-sm btn-primary"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Mark attendance</a>
    @endcan
    @can('students.create')
        <a href="{{ route('students.create') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Admit student</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-people" aria-hidden="true"></i></div>
            <div>
                <div class="stat-value">{{ number_format($stats['students']) }}</div>
                <div class="stat-label">Active students</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div>
            <div>
                <div class="stat-value">{{ $stats['attendance_rate'] !== null ? $stats['attendance_rate'].'%' : '—' }}</div>
                <div class="stat-label">Attendance today</div>
                <small class="text-muted">{{ number_format($stats['attendance_marked']) }} records</small>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon red"><i class="bi bi-receipt" aria-hidden="true"></i></div>
            <div>
                <div class="stat-value">{{ number_format($stats['outstanding'], 2) }}</div>
                <div class="stat-label">Outstanding fees (ETB)</div>
                <small class="text-muted">{{ $stats['invoices_unpaid'] }} unpaid invoices</small>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-chat-dots" aria-hidden="true"></i></div>
            <div>
                <div class="stat-value">{{ number_format($stats['pending_sms']) }}</div>
                <div class="stat-label">SMS pending</div>
                <small class="text-muted">{{ $stats['failed_sms'] }} failed</small>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Teachers</div>
                    <div class="stat-value">{{ $stats['teachers'] }}</div>
                </div>
                <i class="bi bi-person-video3 fs-3 text-primary" aria-hidden="true"></i>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Marks awaiting action</div>
                    <div class="stat-value">{{ $stats['pending_marks'] }}</div>
                </div>
                <i class="bi bi-journal-text fs-3 text-warning" aria-hidden="true"></i>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Published courses</div>
                    <div class="stat-value">{{ $stats['active_courses'] }}</div>
                </div>
                <i class="bi bi-collection-play fs-3 text-success" aria-hidden="true"></i>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-journal-check me-1" aria-hidden="true"></i> Latest attendance registers</span>
                <a href="{{ route('attendance.sessions') }}" class="btn btn-sm btn-outline-secondary">All registers</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th scope="col">Date</th><th scope="col">Class</th><th scope="col">Subject</th><th scope="col" class="text-end">Records</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @forelse ($recentSessions as $session)
                            <tr>
                                <td>{{ $session->date?->format('d M Y') }}</td>
                                <td>{{ $session->gradeLevel?->name }} {{ $session->section?->name }}</td>
                                <td>{{ $session->subject?->name ?? 'General' }}</td>
                                <td class="text-end">{{ $session->records_count }}</td>
                                <td>
                                    @if ($session->locked_at)
                                        <span class="badge-soft gray">Locked</span>
                                    @else
                                        <span class="badge-soft green">Open</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty-state"><i class="bi bi-journal-x" aria-hidden="true"></i>No attendance registers yet.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-megaphone me-1" aria-hidden="true"></i> Announcements</div>
            <div class="list-group list-group-flush">
                @forelse ($announcements as $announcement)
                    <div class="list-group-item">
                        <div class="fw-semibold">{{ $announcement->title }}</div>
                        <div class="small text-muted mb-1">{{ Str::limit(strip_tags($announcement->body), 160) }}</div>
                        <small class="text-muted">{{ $announcement->publish_at?->format('d M Y H:i') }} · {{ ucfirst($announcement->audience) }}</small>
                    </div>
                @empty
                    <div class="list-group-item"><div class="empty-state"><i class="bi bi-megaphone" aria-hidden="true"></i>No announcements published.</div></div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-calendar-event me-1" aria-hidden="true"></i> Upcoming examinations</div>
            <div class="list-group list-group-flush">
                @forelse ($upcomingExams as $exam)
                    <div class="list-group-item d-flex justify-content-between gap-2">
                        <div>
                            <div class="fw-semibold small">{{ $exam->title }}</div>
                            <small class="text-muted">{{ $exam->subject?->name }} · {{ $exam->gradeLevel?->name }} {{ $exam->section?->name }}</small>
                        </div>
                        <span class="badge-soft blue align-self-start">{{ $exam->exam_date?->format('d M') ?? 'TBA' }}</span>
                    </div>
                @empty
                    <div class="list-group-item"><div class="empty-state"><i class="bi bi-calendar-x" aria-hidden="true"></i>No upcoming examinations.</div></div>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i> Outstanding fees by grade</div>
            <div class="card-body">
                @if ($feeByGrade->isEmpty())
                    <p class="text-muted small mb-0">No outstanding fees recorded.</p>
                @else
                    @php($maxOutstanding = max(1, (float) $feeByGrade->max('outstanding')))
                    @foreach ($feeByGrade as $row)
                        <div class="mb-2">
                            <div class="d-flex justify-content-between small">
                                <span>{{ $row->grade }}</span>
                                <strong>{{ number_format((float) $row->outstanding, 2) }} ETB</strong>
                            </div>
                            @php($outstandingRate = round(max(0, min(100, (float) $row->outstanding / $maxOutstanding * 100)), 1))
                            @php($outstandingWidth = (int) round($outstandingRate / 5) * 5)
                            <div class="progress">
                                <div class="progress-bar bg-danger iems-w-pct-{{ $outstandingWidth }}" role="progressbar" aria-valuenow="{{ $outstandingRate }}" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
