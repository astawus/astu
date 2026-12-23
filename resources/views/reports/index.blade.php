@extends('layouts.app')

@section('title', 'Reports')
@section('header', 'Reports & exports')
@section('subtitle', 'Operational reporting from student, attendance, examination, finance and LMS records.')

@section('actions')
    <a href="{{ route('reports.custom.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-sliders me-1" aria-hidden="true"></i>Custom reports</a>
    @can('reports.export')
        <div class="btn-group">
            <button class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-download me-1" aria-hidden="true"></i>Export CSV</button>
            <ul class="dropdown-menu dropdown-menu-end">
                @foreach ($exports as $export)
                    <li><a class="dropdown-item text-capitalize" href="{{ route('reports.export', ['type' => $export, 'academic_year_id' => $year?->id]) }}">{{ $export }}</a></li>
                @endforeach
            </ul>
        </div>
    @endcan
    @can('analytics.view')
        <a href="{{ route('analytics.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-graph-up me-1" aria-hidden="true"></i>Analytics</a>
    @endcan
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Academic year</label>
                <select name="academic_year_id" class="form-select form-select-sm" data-auto-submit aria-label="Academic year">
                    @foreach ($years as $item)
                        <option value="{{ $item->id }}" @selected($year?->id == $item->id)>{{ $item->name }}{{ $item->is_current ? ' (current)' : '' }}</option>
                    @endforeach
                    @if ($years->isEmpty())
                        <option value="">No academic year</option>
                    @endif
                </select>
            </div>
            <div class="col-md-8 small text-muted">
                <div>All figures are computed from the selected academic year where the underlying record supports it. CSV exports always stream live records.</div>
                <div class="mt-1" data-reports-freshness>
                    @if ($cacheFailed)
                        Reports cache unavailable; computed live at {{ $computedAtDisplay }} and nothing was cached.
                    @elseif ($cacheTtl === 0)
                        Computed live at {{ $computedAtDisplay }} (report caching is disabled).
                    @elseif ($cached)
                        Cached result computed {{ $computedAtDisplay }}; cached aggregates can lag behind new records for up to {{ $cacheTtl }} seconds.
                    @else
                        Computed live at {{ $computedAtDisplay }} and cached for up to {{ $cacheTtl }} seconds.
                    @endif
                    @if ($cacheTtl > 0 && ! $cacheFailed)
                        <a href="{{ route('reports.index', array_filter(['academic_year_id' => $year?->id, 'refresh' => 1])) }}" class="link-primary ms-1">Refresh now</a>
                    @endif
                </div>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ $byGrade->sum('total') }}</div><div class="stat-label">Active enrolments</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-calendar-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $attendanceRate !== null ? $attendanceRate.'%' : '—' }}</div><div class="stat-label">Attendance rate</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-journal-bookmark" aria-hidden="true"></i></div><div><div class="stat-value">{{ $subjectRows->count() }}</div><div class="stat-label">Subjects with published results</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-collection-play" aria-hidden="true"></i></div><div><div class="stat-value">{{ $lms['enrollments'] }}</div><div class="stat-label">LMS enrolments</div></div></div></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-people me-1" aria-hidden="true"></i> Student enrolment by grade</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Grade</th><th scope="col" class="text-end">Total</th><th scope="col" class="text-end">Male</th><th scope="col" class="text-end">Female</th></tr></thead>
                    <tbody>
                        @forelse ($byGrade as $row)
                            <tr>
                                <td>{{ $row['grade'] }}</td>
                                <td class="text-end fw-semibold">{{ $row['total'] }}</td>
                                <td class="text-end">{{ $row['male'] }}</td>
                                <td class="text-end">{{ $row['female'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted small">No active enrolments.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-person-lines-fill me-1" aria-hidden="true"></i> Student status totals</div>
            <div class="card-body d-flex flex-wrap gap-3">
                @forelse ($statusTotals as $status => $total)
                    <div class="border rounded p-3 text-center flex-grow-1">
                        <div class="fs-4 fw-bold">{{ $total }}</div>
                        <div class="small text-muted text-capitalize">{{ $status }}</div>
                    </div>
                @empty
                    <div class="text-muted small">No students recorded.</div>
                @endforelse
            </div>
            <div class="card-header border-top"><i class="bi bi-calendar-check me-1" aria-hidden="true"></i> Attendance status totals</div>
            <div class="card-body d-flex flex-wrap gap-3">
                @forelse ($attendance as $status => $total)
                    <div class="border rounded p-3 text-center flex-grow-1">
                        <div class="fs-4 fw-bold">{{ $total }}</div>
                        <div class="small text-muted text-capitalize">{{ $status }}</div>
                    </div>
                @empty
                    <div class="text-muted small">No attendance records.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-journal-bookmark me-1" aria-hidden="true"></i> Subject performance (published marks)</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Subject</th><th scope="col" class="text-end">Average</th><th scope="col" class="text-end">Entries</th></tr></thead>
                    <tbody>
                        @forelse ($subjectRows as $row)
                            <tr>
                                <td>{{ $row['subject'] }}</td>
                                <td class="text-end fw-semibold">{{ number_format($row['average'], 1) }}%</td>
                                <td class="text-end">{{ $row['entries'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted small">No published examination results.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i> Finance by category</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Category</th><th scope="col" class="text-end">Invoices</th><th scope="col" class="text-end">Billed</th><th scope="col" class="text-end">Collected</th><th scope="col" class="text-end">Outstanding</th></tr></thead>
                    <tbody>
                        @forelse ($finance as $row)
                            <tr>
                                <td class="text-capitalize">{{ str_replace('_', ' ', $row['category']) }}</td>
                                <td class="text-end">{{ $row['invoices'] }}</td>
                                <td class="text-end">{{ number_format((float) $row['billed'], 2) }}</td>
                                <td class="text-end text-success">{{ number_format((float) $row['collected'], 2) }}</td>
                                <td class="text-end text-danger">{{ number_format((float) $row['outstanding'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted small">No invoices.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-collection-play me-1" aria-hidden="true"></i> LMS engagement</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-6 col-md-3"><div class="border rounded p-3 text-center"><div class="fs-4 fw-bold">{{ $lms['enrollments'] }}</div><div class="small text-muted">Course enrolments</div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-3 text-center"><div class="fs-4 fw-bold">{{ $lms['completed_lessons'] }}</div><div class="small text-muted">Lessons completed</div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-3 text-center"><div class="fs-4 fw-bold">{{ $lms['assignments'] }}</div><div class="small text-muted">Assignment submissions</div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-3 text-center"><div class="fs-4 fw-bold">{{ $lms['quiz_attempts'] }}</div><div class="small text-muted">Quiz attempts</div></div></div>
        </div>
    </div>
</div>
@endsection
