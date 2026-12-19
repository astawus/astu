@extends('layouts.app')

@section('title', 'Platform dashboard')
@section('header', 'Platform overview')
@section('subtitle', 'Cross-school monitoring for the IEMS deployment.')

@section('content')
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-buildings" aria-hidden="true"></i></div>
            <div>
                <div class="stat-value">{{ number_format($stats['schools']) }}</div>
                <div class="stat-label">Schools</div>
                <small class="text-muted">{{ $stats['active_schools'] }} active</small>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-people" aria-hidden="true"></i></div>
            <div>
                <div class="stat-value">{{ number_format($stats['students']) }}</div>
                <div class="stat-label">Students on record</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon purple"><i class="bi bi-person-video3" aria-hidden="true"></i></div>
            <div>
                <div class="stat-value">{{ number_format($stats['teachers']) }}</div>
                <div class="stat-label">Teachers</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-chat-dots" aria-hidden="true"></i></div>
            <div>
                <div class="stat-value">{{ number_format($stats['pending_sms']) }}</div>
                <div class="stat-label">SMS awaiting delivery</div>
                <small class="text-muted">Queued, processing or unconfigured</small>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-buildings me-1" aria-hidden="true"></i> Schools by enrolment</span>
                <a href="{{ route('platform.schools.index') }}" class="btn btn-sm btn-outline-secondary">All schools</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr><th scope="col">School</th><th scope="col">Code</th><th scope="col" class="text-end">Students</th><th scope="col" class="text-end">Teachers</th><th scope="col">Status</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($perSchool as $school)
                            <tr>
                                <td><a href="{{ route('platform.schools.show', $school) }}" class="fw-semibold text-decoration-none">{{ $school->name }}</a></td>
                                <td><code>{{ $school->code }}</code></td>
                                <td class="text-end">{{ number_format($school->students_count) }}</td>
                                <td class="text-end">{{ number_format($school->teachers_count) }}</td>
                                <td>
                                    <span class="badge-soft {{ $school->status === 'active' ? 'green' : ($school->status === 'pending' ? 'amber' : 'gray') }}">
                                        {{ ucfirst($school->status) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty-state"><i class="bi bi-buildings" aria-hidden="true"></i>No schools registered yet.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-clock-history me-1" aria-hidden="true"></i> Recent activity</span>
                <a href="{{ route('audit.index') }}" class="btn btn-sm btn-outline-secondary">Audit log</a>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($recentAudit as $log)
                    <div class="list-group-item d-flex justify-content-between gap-3">
                        <div>
                            <div class="fw-semibold small">{{ $log->description ?: $log->action }}</div>
                            <small class="text-muted">{{ $log->user?->name ?? 'System' }} · {{ $log->created_at->diffForHumans() }}</small>
                        </div>
                        <code class="small text-muted">{{ $log->action }}</code>
                    </div>
                @empty
                    <div class="list-group-item"><div class="empty-state"><i class="bi bi-shield-check" aria-hidden="true"></i>No activity recorded yet.</div></div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-cash-stack me-1" aria-hidden="true"></i> Finance across schools</div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2"><span class="text-muted small">Billed</span><strong>{{ number_format($finance['billed'], 2) }} ETB</strong></div>
                <div class="d-flex justify-content-between mb-2"><span class="text-muted small">Collected</span><strong class="text-success">{{ number_format($finance['collected'], 2) }} ETB</strong></div>
                <div class="d-flex justify-content-between mb-3"><span class="text-muted small">Outstanding</span><strong class="text-danger">{{ number_format(max(0, $finance['billed'] - $finance['collected']), 2) }} ETB</strong></div>
                @php($collectionRate = $finance['billed'] > 0 ? round($finance['collected'] / $finance['billed'] * 100, 1) : 0)
                @php($collectionWidth = (int) round(max(0, min(100, $collectionRate)) / 5) * 5)
                <div class="progress">
                    <div class="progress-bar bg-success iems-w-pct-{{ $collectionWidth }}" role="progressbar" aria-valuenow="{{ $collectionRate }}" aria-valuemin="0" aria-valuemax="100"></div>
                </div>
                <small class="text-muted">{{ $collectionRate }}% collection rate (verified payments only)</small>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-shield-lock me-1" aria-hidden="true"></i> Tenant isolation</div>
            <div class="card-body small text-muted">
                <p class="mb-2">Platform administrators operate across all schools. Every school-level record is filtered by the active school context.</p>
                <p class="mb-3">Open a school context to work inside a single tenant.</p>
                <a href="{{ route('platform.schools.index') }}" class="btn btn-sm btn-primary"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>Choose a school</a>
            </div>
        </div>
    </div>
</div>
@endsection
