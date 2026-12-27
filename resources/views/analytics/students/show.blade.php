@extends('layouts.app')

@section('title', 'Student monitoring — '.$student->fullName())
@section('header', $student->fullName())
@section('subtitle', ($student->activeEnrollment?->gradeLevel?->name ?? 'No grade').' '.($student->activeEnrollment?->section?->name ?? '').' · '.($student->student_number ?? '').' · '.($year?->name ?? 'No academic year'))

@section('actions')
    <a href="{{ route('analytics.students.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All students</a>
    @can('results.view')
        <a href="{{ route('results.student', ['student' => $student, 'academic_year_id' => $year?->id]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>Results</a>
        <form method="POST" action="{{ route('results.pdf-exports.store', $student) }}" class="d-inline">
            @csrf
            <input type="hidden" name="type" value="{{ \App\Models\PdfExport::TYPE_REPORT_CARD }}">
            <input type="hidden" name="academic_year_id" value="{{ $year?->id }}">
            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Report card PDF</button>
        </form>
    @endcan
@endsection

@section('content')
@php($attendance = $attendanceYear)
@php($attendanceSummary = $attendance['summary'])
@php($learningTotals = $learning['totals'])
@php($thresholds = $attendance['thresholds'])

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="studentMonitorYear">Academic year</label>
                <select id="studentMonitorYear" name="academic_year_id" class="form-select form-select-sm" data-auto-submit aria-label="Academic year">
                    @forelse ($years as $item)
                        <option value="{{ $item->id }}" @selected($year?->id == $item->id)>{{ $item->name }}{{ $item->is_current ? ' (current)' : '' }}</option>
                    @empty
                        <option value="">No academic year configured</option>
                    @endforelse
                </select>
            </div>
            <div class="col-md-8 small text-muted">
                <div>Academic figures use only approved, published examination marks. Attendance uses recorded registers and treats late arrivals as present for the attendance rate.</div>
                <div class="mt-1">Follow-up thresholds: attendance below {{ rtrim(rtrim(number_format((float) $thresholds['min_rate'], 1, '.', ''), '0'), '.') }}%, absence above {{ rtrim(rtrim(number_format((float) $thresholds['absence_rate'], 1, '.', ''), '0'), '.') }}%, or {{ (int) $thresholds['consecutive_absences'] }} consecutive absence day(s).</div>
            </div>
        </form>
    </div>
</div>

@if ($attendance['requires_followup'])
    <div class="alert alert-warning" role="status">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
        <strong>Attendance follow-up required.</strong>
        {{ implode('; ', $attendance['followup_reasons']) }}.
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-percent" aria-hidden="true"></i></div><div><div class="stat-value">{{ $annualSummary['average'] !== null ? number_format($annualSummary['average'], 1).'%' : '—' }}</div><div class="stat-label">Annual average ({{ $year?->name ?? 'no year' }})</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-award" aria-hidden="true"></i></div><div><div class="stat-value">{{ $annualSummary['grade']['grade'] ?? '—' }}</div><div class="stat-label">{{ $annualSummary['grade']['remark'] ?? 'No grade' }}</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-calendar-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $attendanceSummary['rate'] !== null ? number_format($attendanceSummary['rate'], 1).'%' : '—' }}</div><div class="stat-label">Attendance rate (present + late)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-person-x" aria-hidden="true"></i></div><div><div class="stat-value">{{ $attendanceSummary['absence_rate'] !== null ? number_format($attendanceSummary['absence_rate'], 1).'%' : '—' }}</div><div class="stat-label">Absence rate</div></div></div></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-person-badge me-1" aria-hidden="true"></i> Student profile</div>
            <div class="card-body small">
                <div class="row g-2">
                    <div class="col-sm-6"><div class="text-muted">Student number</div><div class="fw-semibold">{{ $student->student_number }}</div></div>
                    <div class="col-sm-6"><div class="text-muted">Status</div><div class="fw-semibold">{{ ucfirst($student->status) }}</div></div>
                    <div class="col-sm-6"><div class="text-muted">Grade / section</div><div class="fw-semibold">{{ $student->activeEnrollment?->gradeLevel?->name ?? 'No active grade' }} {{ $student->activeEnrollment?->section?->name ?? '' }}</div></div>
                    <div class="col-sm-6"><div class="text-muted">Gender / age</div><div class="fw-semibold">{{ ucfirst((string) $student->gender) }} &middot; {{ $student->age() ?? 'Unknown' }}</div></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-calendar-week me-1" aria-hidden="true"></i> Attendance summary</div>
            <div class="card-body">
                <div class="row g-2 text-center">
                    <div class="col"><div class="fs-5 fw-bold">{{ $attendanceSummary['present'] }}</div><div class="small text-muted">Present</div></div>
                    <div class="col"><div class="fs-5 fw-bold">{{ $attendanceSummary['late'] }}</div><div class="small text-muted">Late</div></div>
                    <div class="col"><div class="fs-5 fw-bold">{{ $attendanceSummary['absent'] }}</div><div class="small text-muted">Absent</div></div>
                    <div class="col"><div class="fs-5 fw-bold">{{ $attendanceSummary['excused'] }}</div><div class="small text-muted">Excused</div></div>
                    <div class="col"><div class="fs-5 fw-bold">{{ $attendanceSummary['total'] }}</div><div class="small text-muted">Records</div></div>
                    <div class="col"><div class="fs-5 fw-bold">{{ $attendance['consecutive_absences'] }}</div><div class="small text-muted">Longest absence streak</div></div>
                </div>
                <div class="small text-muted mt-2">Absence streak counts consecutive recorded school days where every register entry for the student was absent. Current academic year only.</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-journal-text" aria-hidden="true"></i></div><div><div class="stat-value">{{ $assignments['total'] }}</div><div class="stat-label">Published assignments</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $assignments['completion_rate'] !== null ? number_format($assignments['completion_rate'], 1).'%' : '—' }}</div><div class="stat-label">{{ $assignments['submitted'] }} of {{ $assignments['total'] }} submitted</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-collection-play" aria-hidden="true"></i></div><div><div class="stat-value">{{ $learningTotals['lesson_rate'] !== null ? number_format($learningTotals['lesson_rate'], 1).'%' : '—' }}</div><div class="stat-label">{{ $learningTotals['lessons_completed'] }} / {{ $learningTotals['lessons_total'] }} lessons completed</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-patch-question" aria-hidden="true"></i></div><div><div class="stat-value">{{ $learningTotals['quizzes_attempted'] }} / {{ $learningTotals['quizzes_total'] }}</div><div class="stat-label">Quizzes attempted</div></div></div></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i> Subject results &mdash; {{ $year?->name ?? 'no academic year' }}</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <caption class="visually-hidden">Published subject results</caption>
                    <thead><tr><th scope="col">Subject</th><th scope="col" class="text-end">Obtained</th><th scope="col" class="text-end">Maximum</th><th scope="col" class="text-end">Percentage</th><th scope="col">Grade</th><th scope="col" class="text-end">Exams</th></tr></thead>
                    <tbody>
                        @forelse ($annualSummary['rows'] as $row)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $row['subject_name'] }}</div>
                                    <small class="text-muted">{{ $row['subject_code'] }}</small>
                                </td>
                                <td class="text-end">{{ number_format($row['obtained'], 2) }}</td>
                                <td class="text-end">{{ number_format($row['maximum'], 2) }}</td>
                                <td class="text-end fw-semibold">{{ $row['percentage'] !== null ? number_format($row['percentage'], 2).'%' : '—' }}</td>
                                <td>
                                    @if ($row['grade'])
                                        <span class="badge-soft {{ ($row['percentage'] ?? 0) >= 50 ? 'green' : 'red' }}">{{ $row['grade']['grade'] }}</span>
                                        <div class="small text-muted">{{ $row['grade']['remark'] ?? '' }}</div>
                                    @else
                                        &mdash;
                                    @endif
                                </td>
                                <td class="text-end">{{ count($row['exams']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-empty-state icon="clipboard-x">No published results for this academic year.</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i> Term averages</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <caption class="visually-hidden">Term averages and attendance</caption>
                    <thead><tr><th scope="col">Term</th><th scope="col" class="text-end">Subjects</th><th scope="col" class="text-end">Average</th><th scope="col">Grade</th><th scope="col" class="text-end">Attendance</th></tr></thead>
                    <tbody>
                        @forelse ($termRows as $row)
                            <tr>
                                <td class="fw-semibold">{{ $row['term']->name }}</td>
                                <td class="text-end">{{ count($row['summary']['rows']) }}</td>
                                <td class="text-end">{{ $row['summary']['average'] !== null ? number_format($row['summary']['average'], 2).'%' : '—' }}</td>
                                <td>{{ $row['summary']['grade']['grade'] ?? '—' }}</td>
                                <td class="text-end">{{ isset($row['attendance']['rate']) && $row['attendance']['rate'] !== null ? number_format($row['attendance']['rate'], 1).'%' : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted small">No terms configured for this academic year.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-journal-bookmark me-1" aria-hidden="true"></i> Examination scores</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <caption class="visually-hidden">Published examination scores</caption>
                    <thead><tr><th scope="col">Exam</th><th scope="col">Subject</th><th scope="col">Date</th><th scope="col" class="text-end">Marks</th><th scope="col" class="text-end">%</th></tr></thead>
                    <tbody>
                        @forelse ($examRows as $examRow)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $examRow['title'] }}</div>
                                    <small class="text-muted">{{ ucfirst(str_replace('_', ' ', $examRow['type'])) }}</small>
                                </td>
                                <td class="small">{{ $examRow['subject'] }}</td>
                                <td class="small text-nowrap">{{ $examRow['date']?->format('d M Y') ?? '—' }}</td>
                                <td class="text-end">{{ $examRow['absent'] ? 'Absent' : number_format((float) $examRow['marks'], 2).' / '.number_format((float) $examRow['max'], 2) }}</td>
                                <td class="text-end">{{ $examRow['percentage'] !== null ? number_format($examRow['percentage'], 1).'%' : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted small">No published examination scores.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-graph-up me-1" aria-hidden="true"></i> Historical comparison across academic years</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <caption class="visually-hidden">Historical academic and attendance comparison</caption>
                    <thead><tr><th scope="col">Academic year</th><th scope="col" class="text-end">Average</th><th scope="col">Grade</th><th scope="col" class="text-end">Attendance</th><th scope="col" class="text-end">Absence</th><th scope="col">Promotion</th></tr></thead>
                    <tbody>
                        @forelse ($history as $row)
                            <tr>
                                <td>
                                    <a href="{{ route('analytics.students.show', ['student' => $student, 'academic_year_id' => $row['year']->id]) }}" class="fw-semibold text-decoration-none">{{ $row['year']->name }}</a>
                                    @if ($row['terms']->isNotEmpty())
                                        <div class="small text-muted">
                                            @foreach ($row['terms'] as $termRow)
                                                {{ $termRow['name'] }}: {{ $termRow['average'] !== null ? number_format($termRow['average'], 1).'%' : 'no marks' }}@if (! $loop->last) &middot; @endif
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td class="text-end">{{ $row['average'] !== null ? number_format($row['average'], 2).'%' : '—' }}</td>
                                <td>{{ $row['grade']['grade'] ?? '—' }}</td>
                                <td class="text-end">{{ $row['attendance_rate'] !== null ? number_format($row['attendance_rate'], 1).'%' : '—' }}</td>
                                <td class="text-end">{{ $row['absence_rate'] !== null ? number_format($row['absence_rate'], 1).'%' : '—' }}</td>
                                <td class="small">
                                    @if ($row['promotion_decision'])
                                        <span class="badge-soft {{ in_array($row['promotion_decision'], ['promote', 'promoted', 'graduate'], true) ? 'green' : 'amber' }}">{{ ucfirst(str_replace('_', ' ', $row['promotion_decision'])) }}</span>
                                    @else
                                        &mdash;
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted small">No historical academic or attendance records are available for this student yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@if (count($trend['rows']) > 0)
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-activity me-1" aria-hidden="true"></i> Performance and attendance trend</div>
        <div class="card-body">
            <canvas id="studentPerformanceChart" height="200" role="img"
                aria-label="Student performance and attendance trend: {{ collect($trend['rows'])->map(fn ($row) => $row['label'].' average '.($row['average'] !== null ? number_format($row['average'], 1).'%' : 'no data').' attendance '.($row['attendance_rate'] !== null ? number_format($row['attendance_rate'], 1).'%' : 'no data'))->implode(', ') }}"
                aria-describedby="studentTrendData"></canvas>
            <details class="small mt-3">
                <summary>View chart data</summary>
                <div class="table-responsive">
                    <table class="table table-sm mb-0" id="studentTrendData">
                        <caption>Student performance and attendance trend data</caption>
                        <thead><tr><th scope="col">Period</th><th scope="col" class="text-end">Average</th><th scope="col" class="text-end">Attendance</th><th scope="col" class="text-end">Absence</th></tr></thead>
                        <tbody>
                            @foreach ($trend['rows'] as $row)
                                <tr>
                                    <td>{{ $row['label'] }}</td>
                                    <td class="text-end">{{ $row['average'] !== null ? number_format($row['average'], 2).'%' : '—' }}</td>
                                    <td class="text-end">{{ $row['attendance_rate'] !== null ? number_format($row['attendance_rate'], 1).'%' : '—' }}</td>
                                    <td class="text-end">{{ $row['absence_rate'] !== null ? number_format($row['absence_rate'], 1).'%' : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </div>
@endif

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-journal-text me-1" aria-hidden="true"></i> Assignment completion</span>
                <span class="badge-soft {{ $assignments['overdue'] > 0 ? 'red' : 'blue' }}">{{ $assignments['overdue'] }} overdue</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <caption class="visually-hidden">Assignment completion</caption>
                    <thead><tr><th scope="col">Assignment</th><th scope="col">Course</th><th scope="col">Due</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @forelse ($assignments['rows'] as $row)
                            <tr>
                                <td class="fw-semibold">{{ $row['assignment']->title }}</td>
                                <td class="small">{{ $row['assignment']->course?->title ?? '—' }}</td>
                                <td class="small text-nowrap">{{ $row['assignment']->due_at?->format('d M Y') ?? 'No due date' }}</td>
                                <td><span class="badge-soft {{ ['graded' => 'green', 'submitted' => 'blue', 'late' => 'amber', 'overdue' => 'red', 'not_submitted' => 'gray'][$row['status']] ?? 'gray' }}">{{ $row['status_label'] }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted small">No published assignments for enrolled courses yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-collection-play me-1" aria-hidden="true"></i> LMS activity and course progress</span>
                <span class="badge-soft blue">{{ $learningTotals['courses'] }} course(s)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <caption class="visually-hidden">LMS course progress</caption>
                    <thead><tr><th scope="col">Course</th><th scope="col" class="text-end">Lessons</th><th scope="col" class="text-end">Assignments</th><th scope="col" class="text-end">Quizzes</th><th scope="col" class="text-end">Packages</th><th scope="col">Last activity</th></tr></thead>
                    <tbody>
                        @forelse ($learning['rows'] as $row)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $row['course']->title }}</div>
                                    <small class="text-muted">{{ $row['course']->code }}</small>
                                </td>
                                <td class="text-end small">{{ $row['lessons_completed'] }} / {{ $row['lessons_total'] }}<div class="text-muted">{{ $row['lesson_rate'] !== null ? number_format($row['lesson_rate'], 1).'%' : '—' }}</div></td>
                                <td class="text-end small">{{ $row['assignments_submitted'] }} / {{ $row['assignments_total'] }}<div class="text-muted">{{ $row['assignment_rate'] !== null ? number_format($row['assignment_rate'], 1).'%' : '—' }}</div></td>
                                <td class="text-end small">{{ $row['quizzes_attempted'] }} / {{ $row['quizzes_total'] }}<div class="text-muted">{{ $row['quiz_average'] !== null ? number_format($row['quiz_average'], 1).'%' : '—' }}</div></td>
                                <td class="text-end small">{{ $row['packages_completed'] }} / {{ $row['packages_total'] }}</td>
                                <td class="small text-nowrap">{{ $row['last_activity_at']?->format('d M Y') ?? 'No activity' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted small">No LMS course enrolment recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-arrow-up-right-circle me-1" aria-hidden="true"></i> Enrolment history</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <caption class="visually-hidden">Enrolment history</caption>
                    <thead><tr><th scope="col">Academic year</th><th scope="col">Grade</th><th scope="col">Section</th><th scope="col">Enrolled</th><th scope="col">Left</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @forelse ($progression['enrollments'] as $enrollment)
                            <tr>
                                <td class="fw-semibold">{{ $enrollment->academicYear?->name ?? '—' }}</td>
                                <td>{{ $enrollment->gradeLevel?->name ?? '—' }}</td>
                                <td>{{ $enrollment->section?->name ?? '—' }}</td>
                                <td class="small text-nowrap">{{ $enrollment->enrolled_on?->format('d M Y') ?? '—' }}</td>
                                <td class="small text-nowrap">{{ $enrollment->left_on?->format('d M Y') ?? '—' }}</td>
                                <td><span class="badge-soft {{ $enrollment->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($enrollment->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted small">No enrolment records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-award me-1" aria-hidden="true"></i> Academic progression and promotion decisions</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <caption class="visually-hidden">Promotion decisions</caption>
                    <thead><tr><th scope="col">Academic year</th><th scope="col">From</th><th scope="col">To</th><th scope="col">Decision</th><th scope="col" class="text-end">Average</th><th scope="col" class="text-end">Attendance</th><th scope="col">Decided</th></tr></thead>
                    <tbody>
                        @forelse ($progression['promotions'] as $row)
                            @php($record = $row['record'])
                            <tr>
                                <td class="fw-semibold">{{ $row['year']?->name ?? '—' }}</td>
                                <td>{{ $record->fromGrade?->name ?? '—' }}</td>
                                <td>{{ $record->toGrade?->name ?? '—' }}</td>
                                <td><span class="badge-soft {{ in_array($record->decision, ['promote', 'promoted', 'graduate'], true) ? 'green' : 'amber' }}">{{ ucfirst(str_replace('_', ' ', (string) $record->decision)) }}</span></td>
                                <td class="text-end">{{ $record->average !== null ? number_format((float) $record->average, 2).'%' : '—' }}</td>
                                <td class="text-end">{{ $record->attendance_rate !== null ? number_format((float) $record->attendance_rate, 1).'%' : '—' }}</td>
                                <td class="small text-nowrap">{{ $record->decided_at?->format('d M Y') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-muted small">No promotion decisions recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@if (count($trend['rows']) > 0)
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script nonce="@cspNonce">
    new Chart(document.getElementById('studentPerformanceChart'), {
        type: 'line',
        data: {
            labels: @json($trend['labels']),
            datasets: [
                {
                    label: 'Average %',
                    data: @json($trend['averages']),
                    borderColor: '#2f6fed',
                    backgroundColor: 'rgba(47,111,237,.12)',
                    fill: false,
                    tension: .3,
                    spanGaps: true
                },
                {
                    label: 'Attendance rate %',
                    data: @json($trend['attendance_rates']),
                    borderColor: '#198754',
                    backgroundColor: 'rgba(25,135,84,.12)',
                    fill: false,
                    tension: .3,
                    spanGaps: true
                },
                {
                    label: 'Absence rate %',
                    data: @json($trend['absence_rates']),
                    borderColor: '#dc3545',
                    backgroundColor: 'rgba(220,53,69,.12)',
                    fill: false,
                    tension: .3,
                    spanGaps: true
                }
            ]
        },
        options: { scales: { y: { beginAtZero: true, max: 100 } } }
    });
</script>
@endif
@endpush
