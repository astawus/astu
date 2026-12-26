<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\IndicatorDefinition;
use App\Models\School;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class MonitoringEvaluationService
{
    public function __construct(protected ComparativeAnalysisService $comparison) {}

    /**
     * Compute the M&E evaluation for one school from recorded data.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function evaluate(School $school, array $filters = [], bool $defaultCurrentYear = false): array
    {
        $analysis = $this->comparison->analyze($school, $filters, false, $defaultCurrentYear);
        $matched = (bool) ($analysis['matched'] ?? true);
        $definitions = IndicatorDefinition::effectiveForSchool($school->id)
            ->where('is_active', true)
            ->values();
        $metrics = $matched ? $this->computeMetrics($school, $analysis) : [];
        $unmatchedReason = 'No academic year or term matches the selected shared period names.';

        $indicators = $definitions
            ->map(fn (IndicatorDefinition $definition) => $this->resultFor($definition, $metrics, $matched, $unmatchedReason))
            ->values()
            ->all();

        $stats = [
            'configured' => count($indicators),
            'with_data' => count(array_filter($indicators, fn (array $indicator) => $indicator['available'])),
            'meets' => count(array_filter($indicators, fn (array $indicator) => $indicator['threshold_status'] === 'meets')),
            'below' => count(array_filter($indicators, fn (array $indicator) => in_array($indicator['threshold_status'], ['below', 'above'], true))),
            'no_data' => count(array_filter($indicators, fn (array $indicator) => ! $indicator['available'])),
        ];

        $registrationMetric = $metrics['registration_trends'] ?? null;

        return [
            'school' => $school,
            'selected' => $analysis['selected'],
            'options' => $analysis['options'],
            'period_label' => $analysis['period_label'],
            'matched' => $matched,
            'has_data' => (bool) $analysis['has_data'],
            'indicators' => $indicators,
            'stats' => $stats,
            'registration_trend' => $registrationMetric['trend'] ?? ['labels' => [], 'values' => [], 'from' => null, 'to' => null],
            'threshold_note' => 'Configured thresholds are school-defined monitoring targets, not official policy standards.',
            'data_note' => 'All figures are observed counts and rates computed from recorded school data. Missing measures are shown as no data rather than estimated.',
        ];
    }

    /**
     * Cross-school M&E overview for platform administrators.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function platformOverview(array $filters = []): array
    {
        $selectedSchoolId = filled($filters['school_id'] ?? null) ? (int) $filters['school_id'] : null;
        $yearName = trim((string) ($filters['academic_year_name'] ?? ''));
        $termName = trim((string) ($filters['academic_term_name'] ?? ''));

        $schools = School::query()
            ->when($selectedSchoolId, fn (Builder $query) => $query->where('id', $selectedSchoolId))
            ->orderBy('name')
            ->get();

        $evaluations = $schools->mapWithKeys(function (School $school) use ($yearName, $termName): array {
            $schoolFilters = [];

            if ($yearName !== '') {
                $schoolFilters['academic_year_name'] = $yearName;
            }

            if ($termName !== '') {
                $schoolFilters['academic_term_name'] = $termName;
            }

            return [$school->id => $this->evaluate($school, $schoolFilters)];
        });

        $rows = $schools->map(function (School $school) use ($evaluations): array {
            $evaluation = $evaluations->get($school->id);
            $byMetric = collect($evaluation['indicators'])->keyBy('metric_key');
            $value = fn (string $key) => $byMetric->get($key)['value'] ?? null;

            return [
                'school' => $school,
                'period_label' => $evaluation['period_label'],
                'has_data' => $evaluation['has_data'],
                'students' => (int) ($value('student_enrollment') ?? 0),
                'attendance_rate' => $value('attendance_rate'),
                'exam_average' => $value('exam_average'),
                'exam_pass_rate' => $value('exam_pass_rate'),
                'promotion_rate' => $value('promotion_rate'),
                'course_completion_rate' => $value('course_completion_rate'),
                'school_performance' => $value('school_performance'),
                'with_data' => $evaluation['stats']['with_data'],
                'configured' => $evaluation['stats']['configured'],
                'meets' => $evaluation['stats']['meets'],
                'below' => $evaluation['stats']['below'],
            ];
        });

        $combinedRate = function (string $metricKey) use ($evaluations): ?float {
            $numerator = 0.0;
            $denominator = 0.0;

            foreach ($evaluations as $evaluation) {
                $metric = collect($evaluation['indicators'])->firstWhere('metric_key', $metricKey);

                if (! is_array($metric) || ! $metric['available'] || $metric['denominator'] === null || (float) $metric['denominator'] <= 0) {
                    continue;
                }

                $numerator += (float) $metric['numerator'];
                $denominator += (float) $metric['denominator'];
            }

            return $denominator > 0 ? round($numerator / $denominator * 100, 1) : null;
        };

        $selectedEvaluation = $selectedSchoolId ? $evaluations->get($selectedSchoolId) : null;

        return [
            'schools' => School::query()->orderBy('name')->get(['id', 'name']),
            'year_names' => AcademicYear::withoutGlobalScopes()
                ->select('name')
                ->distinct()
                ->orderByDesc('name')
                ->pluck('name'),
            'term_names' => AcademicTerm::withoutGlobalScopes()
                ->select('name')
                ->distinct()
                ->orderBy('name')
                ->pluck('name'),
            'filters' => [
                'school_id' => $selectedSchoolId,
                'academic_year_name' => $yearName,
                'academic_term_name' => $termName,
            ],
            'rows' => $rows,
            'selected_evaluation' => $selectedEvaluation,
            'selected_school' => $selectedEvaluation['school'] ?? null,
            'totals' => [
                'schools' => $rows->count(),
                'active_schools' => $schools->where('status', 'active')->count(),
                'schools_with_data' => $rows->filter(fn (array $row) => $row['has_data'])->count(),
                'students' => (int) $rows->sum('students'),
                'attendance_rate' => $combinedRate('attendance_rate'),
                'exam_pass_rate' => $combinedRate('exam_pass_rate'),
                'promotion_rate' => $combinedRate('promotion_rate'),
                'below_threshold' => (int) $rows->sum('below'),
                'meets_threshold' => (int) $rows->sum('meets'),
            ],
            'threshold_note' => 'Configured thresholds are school-defined monitoring targets, not official policy standards.',
            'data_note' => 'All figures are observed counts and rates computed from recorded school data. Missing measures are shown as no data rather than estimated.',
        ];
    }

    /**
     * Compute all metric values for the selected scope.
     *
     * @param  array<string, mixed>  $analysis
     * @return array<string, array<string, mixed>>
     */
    protected function computeMetrics(School $school, array $analysis): array
    {
        $summary = $analysis['summary'];
        $selected = $analysis['selected'];
        $yearId = is_numeric($selected['academic_year_id'] ?? null) ? (int) $selected['academic_year_id'] : null;
        $termId = filled($selected['academic_term_id'] ?? null) ? (int) $selected['academic_term_id'] : null;
        $gradeId = filled($selected['grade_level_id'] ?? null) ? (int) $selected['grade_level_id'] : null;
        $sectionId = filled($selected['section_id'] ?? null) ? (int) $selected['section_id'] : null;
        $subjectId = filled($selected['subject_id'] ?? null) ? (int) $selected['subject_id'] : null;
        $hasTerm = $termId !== null;

        [$from, $to] = $this->periodBounds($analysis);
        $enrollmentScopeNote = $subjectId !== null
            ? ' Enrollment records are not subject-specific; the subject filter does not narrow this indicator.'
            : '';

        $enrollmentQuery = $this->enrollmentQuery($school->id, $yearId, $gradeId, $sectionId);
        $statusCounts = (clone $enrollmentQuery)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total);
        $totalEnrollments = (int) $statusCounts->sum();
        $activeEnrollments = (int) ($statusCounts['active'] ?? 0);
        $completedEnrollments = (int) ($statusCounts['completed'] ?? 0);
        $transferredEnrollments = (int) ($statusCounts['transferred'] ?? 0);
        $withdrawnEnrollments = (int) ($statusCounts['withdrawn'] ?? 0);
        $retainedEnrollments = $activeEnrollments + $completedEnrollments;
        $exitEnrollments = $transferredEnrollments + $withdrawnEnrollments;
        $statusDetail = sprintf(
            'Enrollment status counts: %d active, %d completed, %d transferred, %d withdrawn (of %d records).',
            $activeEnrollments,
            $completedEnrollments,
            $transferredEnrollments,
            $withdrawnEnrollments,
            $totalEnrollments,
        );

        $enrollmentDates = (clone $enrollmentQuery)
            ->whereNotNull('enrolled_on')
            ->pluck('enrolled_on')
            ->map(fn ($date) => Carbon::parse($date)->startOfDay());
        $admissionsInPeriod = ($from !== null && $to !== null)
            ? $enrollmentDates->filter(fn (Carbon $date) => $date->toDateString() >= $from->toDateString() && $date->toDateString() <= $to->toDateString())->count()
            : $enrollmentDates->count();
        $trend = $this->registrationTrend($enrollmentDates, $from, $to);

        $attendanceRecords = (int) $summary['attendance_records'];
        $attendancePresent = (int) $summary['present'] + (int) $summary['late'];
        $attendanceAbsent = (int) $summary['absent'];
        $attendanceExcused = (int) $summary['excused'];
        $examMarks = (int) $summary['exam_marks'];
        $examPassed = (int) $summary['exam_passed'];
        $examFailed = max(0, $examMarks - $examPassed);
        $promotionRecords = (int) $summary['promotion_records'];

        $retentionValue = $totalEnrollments > 0
            ? round($retainedEnrollments / $totalEnrollments * 100, 1)
            : null;
        $dropoutValue = $totalEnrollments > 0
            ? round($exitEnrollments / $totalEnrollments * 100, 1)
            : null;

        $metrics = [
            'student_enrollment' => [
                'value' => (int) $summary['students'],
                'numerator' => (int) $summary['students'],
                'denominator' => null,
                'detail' => sprintf('%d active student enrollment(s) match the selected scope.', (int) $summary['students']).$enrollmentScopeNote,
            ],
            'registration_trends' => [
                'value' => $admissionsInPeriod,
                'numerator' => $admissionsInPeriod,
                'denominator' => null,
                'detail' => ($from !== null && $to !== null
                    ? sprintf(
                        '%d enrollment record(s) dated between %s and %s out of %d enrollment record(s) in scope.',
                        $admissionsInPeriod,
                        $from->toDateString(),
                        $to->toDateString(),
                        $totalEnrollments,
                    )
                    : sprintf('%d enrollment record(s) recorded with an enrolment date; no academic period filter is applied and the monthly trend covers up to the most recent 12 observed months.', $admissionsInPeriod))
                    .$enrollmentScopeNote,
                'trend' => $trend,
            ],
            'attendance_rate' => [
                'value' => $attendanceRecords > 0 ? $summary['attendance_rate'] : null,
                'numerator' => $attendancePresent,
                'denominator' => $attendanceRecords,
                'unavailable_reason' => $attendanceRecords > 0 ? null : 'No recorded attendance registers match the selected scope.',
                'detail' => $attendanceRecords > 0
                    ? sprintf(
                        '%d of %d recorded attendance records were present or late (%d absent, %d excused).',
                        $attendancePresent,
                        $attendanceRecords,
                        $attendanceAbsent,
                        $attendanceExcused,
                    )
                    : null,
            ],
            'absence_rate' => [
                'value' => $attendanceRecords > 0 ? $summary['absence_rate'] : null,
                'numerator' => $attendanceAbsent,
                'denominator' => $attendanceRecords,
                'unavailable_reason' => $attendanceRecords > 0 ? null : 'No recorded attendance registers match the selected scope.',
                'detail' => $attendanceRecords > 0
                    ? sprintf(
                        '%d of %d recorded attendance records were absent; excused absences (%d) are not counted as absent.',
                        $attendanceAbsent,
                        $attendanceRecords,
                        $attendanceExcused,
                    )
                    : null,
            ],
            'exam_average' => [
                'value' => $examMarks > 0 && (float) $summary['exam_maximum'] > 0 ? $summary['exam_average'] : null,
                'numerator' => $summary['exam_obtained'],
                'denominator' => $summary['exam_maximum'],
                'unavailable_reason' => $examMarks > 0 && (float) $summary['exam_maximum'] > 0
                    ? null
                    : 'No non-absent published examination marks match the selected scope.',
                'detail' => $examMarks > 0
                    ? sprintf(
                        '%s of %s marks across %d published exam(s); %d mark(s) at or above the pass mark.',
                        number_format((float) $summary['exam_obtained'], 2),
                        number_format((float) $summary['exam_maximum'], 2),
                        (int) $summary['exams'],
                        $examPassed,
                    )
                    : null,
            ],
            'exam_marks' => [
                'value' => $examMarks,
                'numerator' => $examMarks,
                'denominator' => null,
                'detail' => sprintf('%d non-absent published mark(s) across %d exam(s).', $examMarks, (int) $summary['exams']),
            ],
            'exam_pass_rate' => [
                'value' => $examMarks > 0 ? $summary['exam_pass_rate'] : null,
                'numerator' => $examPassed,
                'denominator' => $examMarks,
                'unavailable_reason' => $examMarks > 0 ? null : 'No non-absent published examination marks match the selected scope.',
                'detail' => $examMarks > 0
                    ? sprintf('%d of %d published mark(s) were at or above the pass mark.', $examPassed, $examMarks)
                    : null,
            ],
            'failure_rate' => [
                'value' => $examMarks > 0 ? round($examFailed / $examMarks * 100, 1) : null,
                'numerator' => $examFailed,
                'denominator' => $examMarks,
                'unavailable_reason' => $examMarks > 0 ? null : 'No non-absent published examination marks match the selected scope.',
                'detail' => $examMarks > 0
                    ? sprintf('%d of %d published mark(s) were below the pass mark.', $examFailed, $examMarks)
                    : null,
            ],
            'retention_rate' => [
                'value' => $retentionValue,
                'numerator' => $retainedEnrollments,
                'denominator' => $totalEnrollments,
                'unavailable_reason' => $totalEnrollments > 0 ? null : 'No enrollment records match the selected academic year, grade and section.',
                'detail' => $totalEnrollments > 0
                    ? sprintf('%d of %d enrollment record(s) are active or completed. %s', $retainedEnrollments, $totalEnrollments, $statusDetail)
                    : null,
            ],
            'promotion_rate' => [
                'value' => ! $hasTerm && $promotionRecords > 0 ? $summary['promotion_rate'] : null,
                'numerator' => (int) $summary['promotions'] + (int) $summary['graduates'],
                'denominator' => $promotionRecords,
                'unavailable_reason' => $hasTerm
                    ? 'Academic-year outcome; select an academic year without a term to include promotion decisions.'
                    : ($promotionRecords > 0 ? null : 'No progression decisions match the selected scope.'),
                'detail' => ! $hasTerm && $promotionRecords > 0
                    ? sprintf(
                        '%d of %d recorded decision(s) promote or graduate (%d promote, %d repeat, %d graduate).',
                        (int) $summary['promotions'] + (int) $summary['graduates'],
                        $promotionRecords,
                        (int) $summary['promotions'],
                        (int) $summary['repeats'],
                        (int) $summary['graduates'],
                    )
                    : null,
            ],
            'graduation_rate' => [
                'value' => ! $hasTerm && $promotionRecords > 0
                    ? round((int) $summary['graduates'] / $promotionRecords * 100, 1)
                    : null,
                'numerator' => (int) $summary['graduates'],
                'denominator' => $promotionRecords,
                'unavailable_reason' => $hasTerm
                    ? 'Academic-year outcome; select an academic year without a term to include graduation decisions.'
                    : ($promotionRecords > 0 ? null : 'No progression decisions match the selected scope.'),
                'detail' => ! $hasTerm && $promotionRecords > 0
                    ? sprintf('%d of %d recorded progression decision(s) resulted in graduation.', (int) $summary['graduates'], $promotionRecords)
                    : null,
            ],
            'dropout_rate' => [
                'value' => $dropoutValue,
                'numerator' => $exitEnrollments,
                'denominator' => $totalEnrollments,
                'unavailable_reason' => $totalEnrollments > 0 ? null : 'No enrollment records match the selected academic year, grade and section.',
                'detail' => $totalEnrollments > 0
                    ? sprintf(
                        '%d of %d enrollment record(s) were transferred (%d) or withdrawn (%d). This is a recorded attrition proxy; no separate dropout reason is captured.',
                        $exitEnrollments,
                        $totalEnrollments,
                        $transferredEnrollments,
                        $withdrawnEnrollments,
                    )
                    : null,
            ],
            'lms_enrollments' => [
                'value' => (int) $summary['lms_enrollments'],
                'numerator' => (int) $summary['lms_enrollments'],
                'denominator' => null,
                'detail' => sprintf(
                    '%d course enrollment(s) in period (%d active, %d completed).',
                    (int) $summary['lms_enrollments'],
                    (int) $summary['lms_active_enrollments'],
                    (int) $summary['course_completions'],
                ),
            ],
            'lms_engagement' => [
                'value' => (int) $summary['lms_engagement'],
                'numerator' => (int) $summary['lms_engagement'],
                'denominator' => null,
                'detail' => sprintf(
                    '%d recorded event(s): %d enrollment(s), %d completed lesson(s), %d quiz attempt(s), %d assignment submission(s).',
                    (int) $summary['lms_engagement'],
                    (int) $summary['lms_enrollments'],
                    (int) $summary['lessons_completed'],
                    (int) $summary['quiz_attempts'],
                    (int) $summary['assignment_submissions'],
                ),
            ],
            'lessons_completed' => [
                'value' => (int) $summary['lessons_completed'],
                'numerator' => (int) $summary['lessons_completed'],
                'denominator' => null,
                'detail' => sprintf('%d lesson progress record(s) were marked completed in the period.', (int) $summary['lessons_completed']),
            ],
            'course_completion_rate' => [
                'value' => (int) $summary['lms_enrollments'] > 0 ? $summary['course_completion_rate'] : null,
                'numerator' => (int) $summary['course_completions'],
                'denominator' => (int) $summary['lms_enrollments'],
                'unavailable_reason' => (int) $summary['lms_enrollments'] > 0
                    ? null
                    : 'No LMS course enrollments match the selected scope and period.',
                'detail' => (int) $summary['lms_enrollments'] > 0
                    ? sprintf(
                        '%d of %d course enrollment(s) were completed.',
                        (int) $summary['course_completions'],
                        (int) $summary['lms_enrollments'],
                    )
                    : null,
            ],
        ];

        $teacherMetrics = $this->teacherWorkloadMetrics(
            $school->id,
            $yearId,
            $gradeId,
            $sectionId,
            $subjectId,
            (int) $summary['students'],
        );
        $metrics['teacher_workload'] = $teacherMetrics;

        $observedRates = array_filter([
            'attendance rate' => $summary['attendance_rate'],
            'examination average' => $summary['exam_average'],
            'pass rate' => $summary['exam_pass_rate'],
            'promotion rate' => ! $hasTerm ? $summary['promotion_rate'] : null,
            'course completion' => $summary['course_completion_rate'],
            'retention rate' => $retentionValue,
        ], fn ($value) => $value !== null);

        $performanceDetail = collect($observedRates)
            ->map(fn ($value, string $label) => sprintf('%s %s%%', $label, number_format((float) $value, 1)))
            ->implode(', ');

        $metrics['school_performance'] = [
            'value' => count($observedRates) > 0 ? round(array_sum($observedRates) / count($observedRates), 1) : null,
            'numerator' => count($observedRates) > 0 ? array_sum($observedRates) : null,
            'denominator' => count($observedRates) > 0 ? count($observedRates) : null,
            'unavailable_reason' => count($observedRates) > 0
                ? null
                : 'No observed percentage rates are available in the selected scope.',
            'detail' => count($observedRates) > 0
                ? sprintf('Unweighted mean of %d observed rate(s): %s.%s', count($observedRates), $performanceDetail, $enrollmentScopeNote)
                : null,
        ];

        return $metrics;
    }

    /**
     * @param  array<string, mixed>  $metrics
     * @return array<string, mixed>
     */
    protected function resultFor(IndicatorDefinition $definition, array $metrics, bool $matched, string $unmatchedReason): array
    {
        $metric = $metrics[$definition->metric_key] ?? null;
        $value = $matched && is_array($metric) ? $metric['value'] : null;
        $available = $matched && is_array($metric) && $value !== null;
        $unit = (string) ($definition->unit ?: 'count');
        $threshold = $definition->performance_threshold !== null ? (float) $definition->performance_threshold : null;
        $direction = $definition->threshold_direction ?: 'at_least';

        $unavailableReason = null;

        if (! $matched) {
            $unavailableReason = $unmatchedReason;
        } elseif (! is_array($metric)) {
            $unavailableReason = 'This metric is not computed for the selected scope.';
        } elseif ($value === null) {
            $unavailableReason = $metric['unavailable_reason'] ?? 'No recorded data matches the selected scope.';
        }

        if (! $available) {
            $status = 'no_data';
        } elseif ($threshold === null) {
            $status = 'no_threshold';
        } elseif ($direction === 'at_most') {
            $status = (float) $value <= $threshold ? 'meets' : 'above';
        } else {
            $status = (float) $value >= $threshold ? 'meets' : 'below';
        }

        return [
            'code' => $definition->code,
            'metric_key' => $definition->metric_key,
            'name' => $definition->name,
            'category' => $definition->category,
            'category_label' => IndicatorDefinition::CATEGORIES[$definition->category] ?? ucfirst((string) $definition->category),
            'definition' => $definition->definition,
            'numerator_label' => $definition->numerator_label,
            'denominator_label' => $definition->denominator_label,
            'calculation_method' => $definition->calculation_method,
            'data_source' => $definition->data_source,
            'reporting_period' => $definition->reporting_period,
            'responsible_unit' => $definition->responsible_unit,
            'performance_threshold' => $threshold,
            'threshold_direction' => $direction,
            'threshold_label' => $threshold === null
                ? 'Not set'
                : ($direction === 'at_most' ? 'At most ' : 'At least ').$this->formatValue($threshold, $unit),
            'unit' => $unit,
            'data_quality' => $definition->data_quality,
            'value' => $available ? (float) $value : null,
            'display_value' => $available ? $this->formatValue($value, $unit) : '-',
            'numerator' => $available && is_array($metric) && isset($metric['numerator']) ? (float) $metric['numerator'] : null,
            'denominator' => $available && is_array($metric) && isset($metric['denominator']) ? (float) $metric['denominator'] : null,
            'available' => $available,
            'unavailable_reason' => $unavailableReason,
            'threshold_status' => $status,
            'threshold_status_label' => match ($status) {
                'meets' => 'Meets threshold',
                'below' => 'Below threshold',
                'above' => 'Above threshold',
                'no_threshold' => 'No threshold set',
                default => 'No data',
            },
            'detail' => $available && is_array($metric) ? ($metric['detail'] ?? '') : '',
            'trend' => $definition->metric_key === 'registration_trends' && is_array($metric) ? ($metric['trend'] ?? null) : null,
        ];
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    protected function periodBounds(array $analysis): array
    {
        $selected = $analysis['selected'];
        $termId = filled($selected['academic_term_id'] ?? null) ? (int) $selected['academic_term_id'] : null;
        $yearId = is_numeric($selected['academic_year_id'] ?? null) ? (int) $selected['academic_year_id'] : null;
        $terms = $analysis['options']['terms'] ?? collect();
        $years = $analysis['options']['years'] ?? collect();
        $term = $termId ? $terms->firstWhere('id', $termId) : null;
        $year = $yearId ? $years->firstWhere('id', $yearId) : null;
        $from = $term?->start_date ?? $year?->start_date;
        $to = $term?->end_date ?? $year?->end_date;

        return [
            $from ? Carbon::parse($from)->startOfDay() : null,
            $to ? Carbon::parse($to)->startOfDay() : null,
        ];
    }

    protected function enrollmentQuery(int $schoolId, ?int $yearId, ?int $gradeId, ?int $sectionId): Builder
    {
        return StudentEnrollment::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->when($yearId, fn (Builder $query) => $query->where('academic_year_id', $yearId))
            ->when($gradeId, fn (Builder $query) => $query->where('grade_level_id', $gradeId))
            ->when($sectionId, fn (Builder $query) => $query->where('section_id', $sectionId));
    }

    /**
     * @param  Collection<int, Carbon>  $dates
     * @return array{labels: array<int, string>, values: array<int, int>, from: ?string, to: ?string}
     */
    protected function registrationTrend(Collection $dates, ?Carbon $from, ?Carbon $to): array
    {
        if ($from !== null && $to !== null) {
            $start = $from->copy()->startOfMonth();
            $end = $to->copy()->endOfMonth();
        } else {
            $earliest = $dates->sortBy(fn (Carbon $date) => $date->timestamp)->first();
            $latest = $dates->sortByDesc(fn (Carbon $date) => $date->timestamp)->first();
            $start = $earliest ? $earliest->copy()->startOfMonth() : Carbon::now()->subMonths(11)->startOfMonth();
            $end = $latest ? $latest->copy()->endOfMonth() : Carbon::now()->endOfMonth();

            if ($start->gt($end)) {
                $start = $end->copy()->startOfMonth();
            }
        }

        if ($start->diffInMonths($end) > 11) {
            $start = $end->copy()->startOfMonth()->subMonths(11);
        }

        $buckets = [];
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            $buckets[$cursor->format('Y-m')] = [
                'label' => $cursor->format('M Y'),
                'count' => 0,
            ];
            $cursor->addMonthNoOverflow();
        }

        foreach ($dates as $date) {
            $key = $date->format('Y-m');

            if (isset($buckets[$key])) {
                $buckets[$key]['count']++;
            }
        }

        return [
            'labels' => array_values(array_map(fn (array $bucket) => $bucket['label'], $buckets)),
            'values' => array_values(array_map(fn (array $bucket) => $bucket['count'], $buckets)),
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function teacherWorkloadMetrics(
        int $schoolId,
        ?int $yearId,
        ?int $gradeId,
        ?int $sectionId,
        ?int $subjectId,
        int $students,
    ): array {
        $hasAssignmentFilter = $yearId !== null || $gradeId !== null || $sectionId !== null || $subjectId !== null;

        $assignmentQuery = TeacherAssignment::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->when($yearId, fn (Builder $query) => $query->where('academic_year_id', $yearId))
            ->when($gradeId, fn (Builder $query) => $query->where('grade_level_id', $gradeId))
            ->when($sectionId, fn (Builder $query) => $query->where('section_id', $sectionId))
            ->when($subjectId, fn (Builder $query) => $query->where('subject_id', $subjectId));

        $assignments = (clone $assignmentQuery)->count();

        $teachersQuery = Teacher::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('status', 'active');

        if ($hasAssignmentFilter) {
            $teacherIds = (clone $assignmentQuery)->select('teacher_id')->distinct()->pluck('teacher_id');
            $teachersQuery->whereIn('id', $teacherIds);
        }

        $teachers = $teachersQuery->count();

        if ($teachers === 0) {
            return [
                'value' => null,
                'numerator' => $students,
                'denominator' => 0,
                'unavailable_reason' => 'No active teachers with matching teaching assignments are recorded in scope.',
                'detail' => sprintf('%d matching teaching assignment(s) recorded; no active teacher matches.', $assignments),
            ];
        }

        $ratio = round($students / $teachers, 2);

        return [
            'value' => $ratio,
            'numerator' => $students,
            'denominator' => $teachers,
            'unavailable_reason' => null,
            'detail' => sprintf(
                '%d active student(s) / %d active teacher(s) with matching assignments = %s students per teacher; %d matching assignment(s) recorded.',
                $students,
                $teachers,
                number_format($ratio, 2),
                $assignments,
            ),
        ];
    }

    protected function formatValue(mixed $value, string $unit): string
    {
        if ($value === null) {
            return '-';
        }

        return match ($unit) {
            'percent' => number_format((float) $value, 1).'%',
            'ratio' => number_format((float) $value, 2),
            'currency' => number_format((float) $value, 2).' ETB',
            default => number_format((float) $value, 0),
        };
    }
}
