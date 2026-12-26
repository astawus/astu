@extends('layouts.app')

@section('title', 'School performance comparison')
@section('header', 'School performance & comparative analysis')
@section('subtitle', $school->name.' - observed school-level indicators across grades, sections, subjects and academic periods. No values are estimated.')

@section('actions')
    <a href="{{ route('analytics.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-activity me-1" aria-hidden="true"></i>Analytics</a>
    <a href="{{ route('analytics.students.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person-lines-fill me-1" aria-hidden="true"></i>Student monitoring</a>
    @if ($canPlatform)
        <a href="{{ route('platform.reports.comparison') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-buildings me-1" aria-hidden="true"></i>Multi-school comparison</a>
    @endif
@endsection

@section('content')
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label" for="comparisonYear">Academic year</label>
                <select id="comparisonYear" name="academic_year_id" class="form-select form-select-sm">
                    <option value="all" @selected((string) ($selected['academic_year_id'] ?? 'all') === 'all')>All academic years</option>
                    @foreach ($options['years'] as $yearItem)
                        <option value="{{ $yearItem->id }}" @selected((string) ($selected['academic_year_id'] ?? '') === (string) $yearItem->id)>{{ $yearItem->name }}{{ $yearItem->is_current ? ' (current)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="comparisonTerm">Academic term</label>
                <select id="comparisonTerm" name="academic_term_id" class="form-select form-select-sm">
                    <option value="">All terms in period</option>
                    @foreach ($options['terms'] as $termItem)
                        <option value="{{ $termItem->id }}" @selected((string) ($selected['academic_term_id'] ?? '') === (string) $termItem->id)>{{ $termItem->academicYear?->name }} - {{ $termItem->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="comparisonGrade">Grade</label>
                <select id="comparisonGrade" name="grade_level_id" class="form-select form-select-sm">
                    <option value="">All grades</option>
                    @foreach ($options['grades'] as $grade)
                        <option value="{{ $grade->id }}" @selected((string) ($selected['grade_level_id'] ?? '') === (string) $grade->id)>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="comparisonSection">Section</label>
                <select id="comparisonSection" name="section_id" class="form-select form-select-sm">
                    <option value="">All sections</option>
                    @foreach ($options['sections'] as $section)
                        <option value="{{ $section->id }}" @selected((string) ($selected['section_id'] ?? '') === (string) $section->id)>{{ $section->gradeLevel?->name }} - {{ $section->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="comparisonSubject">Subject</label>
                <select id="comparisonSubject" name="subject_id" class="form-select form-select-sm">
                    <option value="">All subjects</option>
                    @foreach ($options['subjects'] as $subject)
                        <option value="{{ $subject->id }}" @selected((string) ($selected['subject_id'] ?? '') === (string) $subject->id)>{{ $subject->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-sm btn-primary flex-grow-1">Apply filter</button>
                <a href="{{ route('analytics.comparison') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
        <div class="form-text mt-2">Selecting an academic term restricts the analysis to that term's academic year. Attendance uses recorded registers, examination results use published exams only, progression uses recorded promotion decisions, and LMS activity uses recorded course enrolments, completed lessons, quiz attempts and assignment submissions. Progression decisions are academic-year outcomes, so they are included only when no specific term is selected. Choosing a section also restricts the grade-level and student-scoped breakdowns to the selected section.</div>
    </div>
</div>

@if (! $has_data)
    <div class="alert alert-info" role="status">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        No recorded enrolment, attendance, published examination, progression or LMS activity matches the selected filters ({{ $period_label }}). Nothing has been estimated.
    </div>
@endif

@if (($options['years'] ?? collect())->isEmpty())
    <div class="alert alert-warning" role="status">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
        No academic years are configured for this school yet. Comparisons will remain empty until academic structure and records are added.
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-people" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($summary['students']) }}</div><div class="stat-label">Active students ({{ $period_label }})</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-check2-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['attendance_rate'] !== null ? $summary['attendance_rate'].'%' : '-' }}</div><div class="stat-label">Attendance rate (present + late)</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon red"><i class="bi bi-person-x" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['absence_rate'] !== null ? $summary['absence_rate'].'%' : '-' }}</div><div class="stat-label">Absence rate</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-journal-check" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['exam_average'] !== null ? $summary['exam_average'].'%' : '-' }}</div><div class="stat-label">Published exam average</div></div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="bi bi-award" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['exam_pass_rate'] !== null ? $summary['exam_pass_rate'].'%' : '-' }}</div><div class="stat-label">Examination pass rate</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon amber"><i class="bi bi-arrow-up-right-circle" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['promotion_rate'] !== null ? $summary['promotion_rate'].'%' : '-' }}</div><div class="stat-label">Promotion / graduation rate</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-mortarboard" aria-hidden="true"></i></div><div><div class="stat-value">{{ $summary['course_completion_rate'] !== null ? $summary['course_completion_rate'].'%' : '-' }}</div><div class="stat-label">LMS course completion rate</div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon purple"><i class="bi bi-activity" aria-hidden="true"></i></div><div><div class="stat-value">{{ number_format($summary['lms_engagement']) }}</div><div class="stat-label">LMS engagement events</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i> School indicator detail</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <caption class="visually-hidden">Observed indicator counts for {{ $school->name }}</caption>
            <thead>
                <tr>
                    <th scope="col">Indicator</th>
                    <th scope="col" class="text-end">Observed value</th>
                    <th scope="col">Basis</th>
                </tr>
            </thead>
            <tbody>
                <tr><th scope="row">Attendance records</th><td class="text-end">{{ number_format($summary['attendance_records']) }}</td><td class="small text-muted">{{ number_format($attendanceStatus['present']) }} present, {{ number_format($attendanceStatus['late']) }} late, {{ number_format($attendanceStatus['absent']) }} absent, {{ number_format($attendanceStatus['excused']) }} excused</td></tr>
                <tr><th scope="row">Published exam marks</th><td class="text-end">{{ number_format($summary['exam_marks']) }}</td><td class="small text-muted">{{ number_format($summary['exams']) }} exam(s), {{ number_format($summary['exam_passed']) }} mark(s) at or above the pass mark</td></tr>
                <tr><th scope="row">Promotion decisions</th><td class="text-end">{{ number_format($summary['promotion_records']) }}</td><td class="small text-muted">@if (! empty($selected['academic_term_id'])) Select a full academic year to include academic-year progression decisions. @else {{ number_format($progressionDecisions['promote']) }} promote, {{ number_format($progressionDecisions['repeat']) }} repeat, {{ number_format($progressionDecisions['graduate']) }} graduate @endif</td></tr>
                <tr><th scope="row">Course enrolments</th><td class="text-end">{{ number_format($summary['lms_enrollments']) }}</td><td class="small text-muted">{{ number_format($summary['lms_active_enrollments']) }} active, {{ number_format($summary['course_completions']) }} completed</td></tr>
                <tr><th scope="row">Lessons completed</th><td class="text-end">{{ number_format($summary['lessons_completed']) }}</td><td class="small text-muted">Recorded completed lesson progress entries</td></tr>
                <tr><th scope="row">Quiz attempts</th><td class="text-end">{{ number_format($summary['quiz_attempts']) }}</td><td class="small text-muted">{{ $summary['quiz_average'] !== null ? 'Average score '.$summary['quiz_average'].'%' : 'No scored quiz attempts in period' }}</td></tr>
                <tr><th scope="row">Assignment submissions</th><td class="text-end">{{ number_format($summary['assignment_submissions']) }}</td><td class="small text-muted">Recorded student assignment submissions</td></tr>
            </tbody>
        </table>
    </div>
</div>

@php
    $gradeChart = $byGrade->filter(fn ($row) => $row['attendance_rate'] !== null || $row['exam_average'] !== null || $row['promotion_rate'] !== null)->values();
    $sectionChart = $bySection->filter(fn ($row) => $row['attendance_rate'] !== null || $row['exam_average'] !== null)->values();
    $subjectChart = $bySubject->filter(fn ($row) => $row['exam_average'] !== null || $row['exam_pass_rate'] !== null)->values();
    $periodChart = $byPeriod->filter(fn ($row) => $row['attendance_rate'] !== null || $row['exam_average'] !== null || $row['promotion_rate'] !== null)->values();
    $courseChart = $byCourse->filter(fn ($row) => $row['course_completion_rate'] !== null || $row['lms_engagement'] > 0)->take(12)->values();
    $hasCharts = $gradeChart->isNotEmpty() || $sectionChart->isNotEmpty() || $subjectChart->isNotEmpty() || $periodChart->isNotEmpty() || $courseChart->isNotEmpty();
@endphp

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-layers me-1" aria-hidden="true"></i> Grade comparison</div>
    <div class="card-body">
        @if ($gradeChart->isNotEmpty())
            <canvas id="comparisonGradeChart" role="img" aria-label="Attendance rate, examination average and promotion rate by grade" aria-describedby="gradeChartData"></canvas>
        @else
            <p class="text-muted small mb-0">No attendance, published examination or promotion results are available for grade comparison in this period.</p>
        @endif
        <details class="mt-3">
            <summary class="small text-muted">View chart data</summary>
            <div class="table-responsive mt-2">
                <table id="gradeChartData" class="table table-sm table-hover mb-0">
                    <caption class="visually-hidden">Grade comparison data</caption>
                    <thead>
                        <tr>
                            <th scope="col">Grade</th>
                            <th scope="col" class="text-end">Students</th>
                            <th scope="col" class="text-end">Attendance records</th>
                            <th scope="col" class="text-end">Attendance rate</th>
                            <th scope="col" class="text-end">Exam marks</th>
                            <th scope="col" class="text-end">Exam average</th>
                            <th scope="col" class="text-end">Pass rate</th>
                            <th scope="col" class="text-end">Promotion rate</th>
                            <th scope="col" class="text-end">LMS completions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($byGrade as $row)
                            <tr>
                                <th scope="row">{{ $row['label'] }}</th>
                                <td class="text-end">{{ number_format($row['students']) }}</td>
                                <td class="text-end">{{ number_format($row['attendance_records']) }}</td>
                                <td class="text-end">{{ $row['attendance_rate'] !== null ? $row['attendance_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ number_format($row['exam_marks']) }}</td>
                                <td class="text-end">{{ $row['exam_average'] !== null ? $row['exam_average'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['exam_pass_rate'] !== null ? $row['exam_pass_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['promotion_rate'] !== null ? $row['promotion_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ number_format($row['course_completions']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Section comparison</div>
    <div class="card-body">
        @if ($sectionChart->isNotEmpty())
            <canvas id="comparisonSectionChart" role="img" aria-label="Attendance rate and examination average by section" aria-describedby="sectionChartData"></canvas>
        @else
            <p class="text-muted small mb-0">No attendance or published examination results are available for section comparison in this period.</p>
        @endif
        <details class="mt-3">
            <summary class="small text-muted">View chart data</summary>
            <div class="table-responsive mt-2">
                <table id="sectionChartData" class="table table-sm table-hover mb-0">
                    <caption class="visually-hidden">Section comparison data</caption>
                    <thead>
                        <tr>
                            <th scope="col">Grade</th>
                            <th scope="col">Section</th>
                            <th scope="col" class="text-end">Students</th>
                            <th scope="col" class="text-end">Attendance rate</th>
                            <th scope="col" class="text-end">Absence rate</th>
                            <th scope="col" class="text-end">Exam average</th>
                            <th scope="col" class="text-end">Pass rate</th>
                            <th scope="col" class="text-end">Promotion rate</th>
                            <th scope="col" class="text-end">Course completion</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($bySection as $row)
                            <tr>
                                <td>{{ $row['grade'] }}</td>
                                <th scope="row">{{ $row['section'] }}</th>
                                <td class="text-end">{{ number_format($row['students']) }}</td>
                                <td class="text-end">{{ $row['attendance_rate'] !== null ? $row['attendance_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['absence_rate'] !== null ? $row['absence_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['exam_average'] !== null ? $row['exam_average'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['exam_pass_rate'] !== null ? $row['exam_pass_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['promotion_rate'] !== null ? $row['promotion_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ $row['course_completion_rate'] !== null ? $row['course_completion_rate'].'%' : '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-muted small">No sections are configured for the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-xl-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-journal-bookmark me-1" aria-hidden="true"></i> Subject comparison</div>
            <div class="card-body">
                @if ($subjectChart->isNotEmpty())
                    <canvas id="comparisonSubjectChart" role="img" aria-label="Examination average and pass rate by subject" aria-describedby="subjectChartData"></canvas>
                @else
                    <p class="text-muted small mb-0">No published examination results are available for subject comparison in this period.</p>
                @endif
                <details class="mt-3">
                    <summary class="small text-muted">View chart data</summary>
                    <div class="table-responsive mt-2">
                        <table id="subjectChartData" class="table table-sm table-hover mb-0">
                            <caption class="visually-hidden">Subject comparison data</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Subject</th>
                                    <th scope="col" class="text-end">Attendance rate</th>
                                    <th scope="col" class="text-end">Exam marks</th>
                                    <th scope="col" class="text-end">Exam average</th>
                                    <th scope="col" class="text-end">Pass rate</th>
                                    <th scope="col" class="text-end">LMS enrolments</th>
                                    <th scope="col" class="text-end">Course completion</th>
                                    <th scope="col" class="text-end">Lessons completed</th>
                                    <th scope="col" class="text-end">Quiz attempts</th>
                                    <th scope="col" class="text-end">Assignment submissions</th>
                                    <th scope="col" class="text-end">LMS engagement</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($bySubject as $row)
                                    <tr>
                                        <th scope="row">{{ $row['label'] }}</th>
                                        <td class="text-end">{{ $row['attendance_rate'] !== null ? $row['attendance_rate'].'%' : '-' }}</td>
                                        <td class="text-end">{{ number_format($row['exam_marks']) }}</td>
                                        <td class="text-end">{{ $row['exam_average'] !== null ? $row['exam_average'].'%' : '-' }}</td>
                                        <td class="text-end">{{ $row['exam_pass_rate'] !== null ? $row['exam_pass_rate'].'%' : '-' }}</td>
                                        <td class="text-end">{{ number_format($row['lms_enrollments']) }}</td>
                                        <td class="text-end">{{ $row['course_completion_rate'] !== null ? $row['course_completion_rate'].'%' : '-' }}</td>
                                        <td class="text-end">{{ number_format($row['lessons_completed']) }}</td>
                                        <td class="text-end">{{ number_format($row['quiz_attempts']) }}</td>
                                        <td class="text-end">{{ number_format($row['assignment_submissions']) }}</td>
                                        <td class="text-end">{{ number_format($row['lms_engagement']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="11" class="text-muted small">No subjects are configured for this school.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
        </div>
    </div>
    <div class="col-xl-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-calendar-range me-1" aria-hidden="true"></i> Academic year and term comparison</div>
            <div class="card-body">
                @if ($periodChart->isNotEmpty())
                    <canvas id="comparisonPeriodChart" role="img" aria-label="Attendance rate, examination average and promotion rate by academic period" aria-describedby="periodChartData"></canvas>
                @else
                    <p class="text-muted small mb-0">No term or academic year records are available for period comparison.</p>
                @endif
                <details class="mt-3">
                    <summary class="small text-muted">View chart data</summary>
                    <div class="table-responsive mt-2">
                        <table id="periodChartData" class="table table-sm table-hover mb-0">
                            <caption class="visually-hidden">Academic year and term comparison data</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Period</th>
                                    <th scope="col" class="text-end">Students</th>
                                    <th scope="col" class="text-end">Attendance records</th>
                                    <th scope="col" class="text-end">Attendance rate</th>
                                    <th scope="col" class="text-end">Exam average</th>
                                    <th scope="col" class="text-end">Pass rate</th>
                                    <th scope="col" class="text-end">Promotion rate</th>
                                    <th scope="col" class="text-end">LMS engagement</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($byPeriod as $row)
                                    <tr>
                                        <th scope="row">{{ $row['label'] }}</th>
                                        <td class="text-end">{{ number_format($row['students']) }}</td>
                                        <td class="text-end">{{ number_format($row['attendance_records']) }}</td>
                                        <td class="text-end">{{ $row['attendance_rate'] !== null ? $row['attendance_rate'].'%' : '-' }}</td>
                                        <td class="text-end">{{ $row['exam_average'] !== null ? $row['exam_average'].'%' : '-' }}</td>
                                        <td class="text-end">{{ $row['exam_pass_rate'] !== null ? $row['exam_pass_rate'].'%' : '-' }}</td>
                                        <td class="text-end">{{ $row['promotion_rate'] !== null ? $row['promotion_rate'].'%' : '-' }}</td>
                                        <td class="text-end">{{ number_format($row['lms_engagement']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="text-muted small">No academic periods are available for the selected filters.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-collection-play me-1" aria-hidden="true"></i> LMS engagement and course completion</div>
    <div class="card-body">
        @if ($courseChart->isNotEmpty())
            <canvas id="comparisonCourseChart" role="img" aria-label="Course completion rate by course" aria-describedby="courseChartData"></canvas>
        @else
            <p class="text-muted small mb-0">No LMS course enrolments or activity are recorded for the selected filters.</p>
        @endif
        <details class="mt-3">
            <summary class="small text-muted">View chart data</summary>
            <div class="table-responsive mt-2">
                <table id="courseChartData" class="table table-sm table-hover mb-0">
                    <caption class="visually-hidden">LMS course engagement and completion data</caption>
                    <thead>
                        <tr>
                            <th scope="col">Course</th>
                            <th scope="col" class="text-end">Enrolments</th>
                            <th scope="col" class="text-end">Completions</th>
                            <th scope="col" class="text-end">Completion rate</th>
                            <th scope="col" class="text-end">Lessons completed</th>
                            <th scope="col" class="text-end">Quiz attempts</th>
                            <th scope="col" class="text-end">Quiz average</th>
                            <th scope="col" class="text-end">Assignment submissions</th>
                            <th scope="col" class="text-end">Engagement events</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($byCourse as $row)
                            <tr>
                                <th scope="row">
                                    {{ $row['course'] }}
                                    @if ($row['code'] !== '')
                                        <span class="small text-muted d-block">{{ $row['code'] }}</span>
                                    @endif
                                </th>
                                <td class="text-end">{{ number_format($row['enrollments']) }}</td>
                                <td class="text-end">{{ number_format($row['completions']) }}</td>
                                <td class="text-end">{{ $row['course_completion_rate'] !== null ? $row['course_completion_rate'].'%' : '-' }}</td>
                                <td class="text-end">{{ number_format($row['lessons_completed']) }}</td>
                                <td class="text-end">{{ number_format($row['quiz_attempts']) }}</td>
                                <td class="text-end">{{ $row['quiz_average'] !== null ? $row['quiz_average'].'%' : '-' }}</td>
                                <td class="text-end">{{ number_format($row['assignment_submissions']) }}</td>
                                <td class="text-end">{{ number_format($row['lms_engagement']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-muted small">No LMS course activity in the selected period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</div>

<div class="alert alert-light border small">
    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
    All figures are observed counts and rates derived from recorded school data. Missing measures are shown as a dash rather than estimated. Comparative indicators are intended to support review and intervention; they are not predictions and must not independently determine admission, promotion, retention, punishment or graduation.
</div>
@endsection

@push('scripts')
@if ($hasCharts)
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script nonce="@cspNonce">
    @if ($gradeChart->isNotEmpty())
    new Chart(document.getElementById('comparisonGradeChart'), {
        type: 'bar',
        data: {
            labels: @json($gradeChart->pluck('label')),
            datasets: [
                { label: 'Attendance rate %', data: @json($gradeChart->pluck('attendance_rate')), backgroundColor: 'rgba(47,111,237,.7)' },
                { label: 'Exam average %', data: @json($gradeChart->pluck('exam_average')), backgroundColor: 'rgba(25,135,84,.7)' },
                { label: 'Promotion rate %', data: @json($gradeChart->pluck('promotion_rate')), backgroundColor: 'rgba(255,193,7,.7)' }
            ]
        },
        options: { scales: { y: { beginAtZero: true, max: 100 } } }
    });
    @endif
    @if ($sectionChart->isNotEmpty())
    new Chart(document.getElementById('comparisonSectionChart'), {
        type: 'bar',
        data: {
            labels: @json($sectionChart->pluck('label')),
            datasets: [
                { label: 'Attendance rate %', data: @json($sectionChart->pluck('attendance_rate')), backgroundColor: 'rgba(47,111,237,.7)' },
                { label: 'Exam average %', data: @json($sectionChart->pluck('exam_average')), backgroundColor: 'rgba(25,135,84,.7)' }
            ]
        },
        options: { scales: { y: { beginAtZero: true, max: 100 } } }
    });
    @endif
    @if ($subjectChart->isNotEmpty())
    new Chart(document.getElementById('comparisonSubjectChart'), {
        type: 'bar',
        data: {
            labels: @json($subjectChart->pluck('label')),
            datasets: [
                { label: 'Exam average %', data: @json($subjectChart->pluck('exam_average')), backgroundColor: 'rgba(47,111,237,.7)' },
                { label: 'Pass rate %', data: @json($subjectChart->pluck('exam_pass_rate')), backgroundColor: 'rgba(25,135,84,.7)' }
            ]
        },
        options: { indexAxis: 'y', scales: { x: { beginAtZero: true, max: 100 } } }
    });
    @endif
    @if ($periodChart->isNotEmpty())
    new Chart(document.getElementById('comparisonPeriodChart'), {
        type: 'line',
        data: {
            labels: @json($periodChart->pluck('label')),
            datasets: [
                { label: 'Attendance rate %', data: @json($periodChart->pluck('attendance_rate')), borderColor: '#2f6fed', backgroundColor: 'rgba(47,111,237,.12)', fill: false, tension: .3, spanGaps: true },
                { label: 'Exam average %', data: @json($periodChart->pluck('exam_average')), borderColor: '#198754', backgroundColor: 'rgba(25,135,84,.12)', fill: false, tension: .3, spanGaps: true },
                { label: 'Promotion rate %', data: @json($periodChart->pluck('promotion_rate')), borderColor: '#ffc107', backgroundColor: 'rgba(255,193,7,.12)', fill: false, tension: .3, spanGaps: true }
            ]
        },
        options: { scales: { y: { beginAtZero: true, max: 100 } } }
    });
    @endif
    @if ($courseChart->isNotEmpty())
    new Chart(document.getElementById('comparisonCourseChart'), {
        type: 'bar',
        data: {
            labels: @json($courseChart->pluck('course')),
            datasets: [
                { label: 'Course completion rate %', data: @json($courseChart->pluck('course_completion_rate')), backgroundColor: 'rgba(111,66,193,.7)' }
            ]
        },
        options: { indexAxis: 'y', scales: { x: { beginAtZero: true, max: 100 } } }
    });
    @endif
</script>
@endif
@endpush
