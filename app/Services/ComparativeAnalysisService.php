<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\LessonProgress;
use App\Models\PromotionRecord;
use App\Models\QuizAttempt;
use App\Models\School;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ComparativeAnalysisService
{
    /**
     * School-level indicators and comparative analysis for one school.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function analyze(
        School $school,
        array $filters,
        bool $includeComparisons = true,
        bool $defaultCurrentYear = false,
    ): array {
        $scope = $this->resolveScope($school, $filters, $defaultCurrentYear);

        if (! $scope['matched']) {
            return $this->emptyAnalysis($school, $scope);
        }

        $baseFilters = [
            'year_id' => $scope['year']?->id,
            'term_id' => $scope['term']?->id,
            'grade_id' => $scope['grade']?->id,
            'section_id' => $scope['section']?->id,
            'subject_id' => $scope['subject']?->id,
        ];
        $period = $this->periodDates($scope);
        $studentIds = $this->scopedStudentIds($school->id, $baseFilters);
        $studentMap = $this->studentEnrollmentMap($school->id, $baseFilters);

        $students = $this->activeStudentsCount($school->id, $baseFilters);
        $attendance = $this->attendanceMetrics($school->id, $baseFilters);
        $exams = $this->examMetrics($school->id, $baseFilters);
        $promotions = $scope['term'] !== null
            ? $this->promotionMetrics(collect())
            : $this->promotionMetrics($this->promotionRecords(
                $school->id,
                $scope['year']?->id,
                $scope['grade']?->id,
                $studentIds,
            ));
        $lms = $this->lmsSummary($school->id, $this->lmsFilters($baseFilters, $period), $studentIds);

        $summary = [
            'students' => $students,
            ...$attendance,
            ...$exams,
            ...$promotions,
            ...$lms,
        ];

        $hasData = $summary['students'] > 0
            || $summary['attendance_records'] > 0
            || $summary['exam_marks'] > 0
            || $summary['promotion_records'] > 0
            || $summary['lms_engagement'] > 0;

        $data = [
            'school' => $school,
            'matched' => true,
            'selected' => $this->selectedFilters($scope),
            'options' => $scope['options'],
            'period_label' => $this->periodLabel($scope),
            'summary' => $summary,
            'has_data' => $hasData,
            'attendanceStatus' => [
                'present' => $attendance['present'],
                'late' => $attendance['late'],
                'absent' => $attendance['absent'],
                'excused' => $attendance['excused'],
            ],
            'progressionDecisions' => [
                'promote' => $promotions['promotions'],
                'repeat' => $promotions['repeats'],
                'graduate' => $promotions['graduates'],
            ],
            'byGrade' => collect(),
            'bySection' => collect(),
            'bySubject' => collect(),
            'byPeriod' => collect(),
            'byCourse' => collect(),
        ];

        if (! $includeComparisons) {
            return $data;
        }

        $data['byGrade'] = $this->gradeComparison($school, $baseFilters, $scope, $studentMap, $studentIds);
        $data['bySection'] = $this->sectionComparison($school, $baseFilters, $scope, $studentMap, $studentIds);
        $data['bySubject'] = $this->subjectComparison($school, $baseFilters, $scope, $studentIds);
        $data['byPeriod'] = $this->periodComparison($school, $baseFilters, $scope);
        $data['byCourse'] = $this->courseComparison($school, $baseFilters, $period, $studentIds);

        return $data;
    }

    /**
     * Cross-school comparative analysis for platform administrators.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function compareSchools(array $filters): array
    {
        $selectedSchoolId = filled($filters['school_id'] ?? null) ? (int) $filters['school_id'] : null;
        $yearName = trim((string) ($filters['academic_year_name'] ?? ''));
        $termName = trim((string) ($filters['academic_term_name'] ?? ''));

        $schools = School::query()
            ->when($selectedSchoolId, fn (Builder $query) => $query->where('id', $selectedSchoolId))
            ->orderBy('name')
            ->get();

        $rows = $schools->map(function (School $school) use ($yearName, $termName): array {
            $schoolFilters = [];

            if ($yearName !== '') {
                $schoolFilters['academic_year_name'] = $yearName;
            }

            if ($termName !== '') {
                $schoolFilters['academic_term_name'] = $termName;
            }

            $analysis = $this->analyze($school, $schoolFilters, false);

            return [
                'school' => $school,
                'period_label' => $analysis['period_label'],
                'has_data' => $analysis['has_data'],
                ...$analysis['summary'],
            ];
        });

        $attendanceRecords = (int) $rows->sum('attendance_records');
        $attendancePresent = (int) $rows->sum('present') + (int) $rows->sum('late');
        $examMaximum = (float) $rows->sum('exam_maximum');
        $examObtained = (float) $rows->sum('exam_obtained');
        $examMarks = (int) $rows->sum('exam_marks');
        $examPassed = (int) $rows->sum('exam_passed');
        $promotionRecords = (int) $rows->sum('promotion_records');
        $promoted = (int) $rows->sum('promotions') + (int) $rows->sum('graduates');
        $enrollments = (int) $rows->sum('lms_enrollments');
        $completions = (int) $rows->sum('course_completions');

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
            'totals' => [
                'schools' => $rows->count(),
                'active_schools' => $rows->filter(fn (array $row) => $row['school']->status === 'active')->count(),
                'students' => (int) $rows->sum('students'),
                'attendance_records' => $attendanceRecords,
                'attendance_rate' => $attendanceRecords > 0
                    ? round($attendancePresent / $attendanceRecords * 100, 1)
                    : null,
                'absence_rate' => $attendanceRecords > 0
                    ? round((int) $rows->sum('absent') / $attendanceRecords * 100, 1)
                    : null,
                'exam_marks' => $examMarks,
                'exam_average' => $examMaximum > 0
                    ? round($examObtained / $examMaximum * 100, 1)
                    : null,
                'exam_pass_rate' => $examMarks > 0
                    ? round($examPassed / $examMarks * 100, 1)
                    : null,
                'promotion_records' => $promotionRecords,
                'promotion_rate' => $promotionRecords > 0
                    ? round($promoted / $promotionRecords * 100, 1)
                    : null,
                'lms_enrollments' => $enrollments,
                'course_completions' => $completions,
                'course_completion_rate' => $enrollments > 0
                    ? round($completions / $enrollments * 100, 1)
                    : null,
                'lms_engagement' => (int) $rows->sum('lms_engagement'),
                'lessons_completed' => (int) $rows->sum('lessons_completed'),
                'quiz_attempts' => (int) $rows->sum('quiz_attempts'),
                'assignment_submissions' => (int) $rows->sum('assignment_submissions'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function resolveScope(School $school, array $filters, bool $defaultCurrentYear): array
    {
        $years = AcademicYear::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();
        $terms = AcademicTerm::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->with(['academicYear' => fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('start_date')
            ->orderBy('sequence')
            ->get();
        $grades = GradeLevel::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->orderBy('level')
            ->orderBy('name')
            ->get();
        $sections = Section::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->with(['gradeLevel' => fn ($query) => $query->withoutGlobalScopes()])
            ->get()
            ->sortBy(fn (Section $section) => [$section->gradeLevel?->level ?? 0, $section->name])
            ->values();
        $subjects = Subject::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->orderBy('name')
            ->get();

        $matched = true;
        $year = null;
        $requestedYear = $filters['academic_year_id'] ?? null;

        if ($requestedYear === 'all') {
            $year = null;
        } elseif (filled($requestedYear)) {
            $year = AcademicYear::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->findOrFail((int) $requestedYear);
        } elseif (filled($filters['academic_year_name'] ?? null)) {
            $year = $years->firstWhere('name', trim((string) $filters['academic_year_name']));

            if ($year === null) {
                $matched = false;
            }
        } elseif ($defaultCurrentYear) {
            $year = $years->firstWhere('is_current', true) ?? $years->first();
        }

        $term = null;
        $requestedTerm = $filters['academic_term_id'] ?? null;

        if (filled($requestedTerm)) {
            $term = AcademicTerm::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->with(['academicYear' => fn ($query) => $query->withoutGlobalScopes()])
                ->findOrFail((int) $requestedTerm);
            $year = $term->academicYear
                ?? AcademicYear::withoutGlobalScopes()->find($term->academic_year_id);
        } elseif (filled($filters['academic_term_name'] ?? null)) {
            $termName = trim((string) $filters['academic_term_name']);
            $candidates = $terms->filter(fn (AcademicTerm $candidate) => $candidate->name === $termName);

            if ($year !== null) {
                $candidates = $candidates->filter(fn (AcademicTerm $candidate) => (int) $candidate->academic_year_id === (int) $year->id);
            }

            $term = $candidates->sortByDesc('start_date')->first();

            if ($term === null) {
                $matched = false;
            } elseif ($year === null) {
                $year = $term->academicYear
                    ?? AcademicYear::withoutGlobalScopes()->find($term->academic_year_id);
            }
        }

        $grade = null;
        if (filled($filters['grade_level_id'] ?? null)) {
            $grade = GradeLevel::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->findOrFail((int) $filters['grade_level_id']);
        }

        $section = null;
        if (filled($filters['section_id'] ?? null)) {
            $section = Section::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->with(['gradeLevel' => fn ($query) => $query->withoutGlobalScopes()])
                ->findOrFail((int) $filters['section_id']);
        }

        $subject = null;
        if (filled($filters['subject_id'] ?? null)) {
            $subject = Subject::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->findOrFail((int) $filters['subject_id']);
        }

        $periods = collect();

        if ($matched) {
            $periodYears = $year ? collect([$year]) : $years->sortBy('start_date')->values();

            if ($term !== null) {
                $periods->push($this->periodDefinition($year, $term, false));
            } else {
                foreach ($periodYears as $periodYear) {
                    $yearTerms = $terms
                        ->where('academic_year_id', $periodYear->id)
                        ->sortBy(fn (AcademicTerm $candidate) => [$candidate->sequence, $candidate->start_date?->timestamp ?? 0])
                        ->values();

                    if ($yearTerms->isEmpty()) {
                        $periods->push($this->periodDefinition($periodYear, null, true));
                    } else {
                        foreach ($yearTerms as $index => $yearTerm) {
                            $periods->push($this->periodDefinition(
                                $periodYear,
                                $yearTerm,
                                $index === $yearTerms->count() - 1,
                            ));
                        }
                    }
                }
            }
        }

        return [
            'matched' => $matched,
            'year' => $year,
            'term' => $term,
            'grade' => $grade,
            'section' => $section,
            'subject' => $subject,
            'options' => [
                'years' => $years,
                'terms' => $terms,
                'grades' => $grades,
                'sections' => $sections,
                'subjects' => $subjects,
            ],
            'periods' => $periods,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function periodDefinition(?AcademicYear $year, ?AcademicTerm $term, bool $includesYearOutcomes): array
    {
        $start = $term?->start_date ?? $year?->start_date;
        $end = $term?->end_date ?? $year?->end_date;

        return [
            'key' => 'y'.($year?->id ?? 0).'-t'.($term?->id ?? 'all'),
            'label' => trim(($year?->name ?? 'Year').($term ? ' · '.$term->name : '')),
            'year_id' => $year?->id,
            'term_id' => $term?->id,
            'start' => $start?->toDateString(),
            'end' => $end?->toDateString(),
            'includes_year_outcomes' => $includesYearOutcomes,
        ];
    }

    /**
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function selectedFilters(array $scope): array
    {
        return [
            'academic_year_id' => $scope['year']?->id ?? 'all',
            'academic_term_id' => $scope['term']?->id,
            'grade_level_id' => $scope['grade']?->id,
            'section_id' => $scope['section']?->id,
            'subject_id' => $scope['subject']?->id,
        ];
    }

    /**
     * @param  array<string, mixed>  $scope
     */
    protected function periodLabel(array $scope): string
    {
        if ($scope['term'] !== null) {
            return trim(($scope['year']?->name ?? '').' · '.$scope['term']->name);
        }

        if ($scope['year'] !== null) {
            return $scope['year']->name;
        }

        return 'All academic years';
    }

    /**
     * @param  array<string, mixed>  $scope
     * @return array{from: ?string, to: ?string}
     */
    protected function periodDates(array $scope): array
    {
        if ($scope['term'] !== null) {
            return [
                'from' => $scope['term']->start_date?->toDateString(),
                'to' => $scope['term']->end_date?->toDateString(),
            ];
        }

        if ($scope['year'] !== null) {
            return [
                'from' => $scope['year']->start_date?->toDateString(),
                'to' => $scope['year']->end_date?->toDateString(),
            ];
        }

        return ['from' => null, 'to' => null];
    }

    /**
     * @param  array<string, mixed>  $baseFilters
     * @param  array{from: ?string, to: ?string}  $period
     * @return array<string, mixed>
     */
    protected function lmsFilters(array $baseFilters, array $period): array
    {
        return [
            'subject_id' => $baseFilters['subject_id'] ?? null,
            'from' => $period['from'],
            'to' => $period['to'],
        ];
    }

    /**
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    protected function emptyAnalysis(School $school, array $scope): array
    {
        return [
            'school' => $school,
            'matched' => false,
            'selected' => $this->selectedFilters($scope),
            'options' => $scope['options'],
            'period_label' => 'No matching academic period or filters',
            'summary' => $this->emptySummary(),
            'has_data' => false,
            'attendanceStatus' => ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0],
            'progressionDecisions' => ['promote' => 0, 'repeat' => 0, 'graduate' => 0],
            'byGrade' => collect(),
            'bySection' => collect(),
            'bySubject' => collect(),
            'byPeriod' => collect(),
            'byCourse' => collect(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptySummary(): array
    {
        return [
            'students' => 0,
            'attendance_records' => 0,
            'present' => 0,
            'late' => 0,
            'absent' => 0,
            'excused' => 0,
            'attendance_rate' => null,
            'absence_rate' => null,
            'exams' => 0,
            'exam_marks' => 0,
            'exam_obtained' => 0.0,
            'exam_maximum' => 0.0,
            'exam_passed' => 0,
            'exam_average' => null,
            'exam_pass_rate' => null,
            'promotion_records' => 0,
            'promotions' => 0,
            'repeats' => 0,
            'graduates' => 0,
            'promotion_rate' => null,
            'lms_enrollments' => 0,
            'lms_active_enrollments' => 0,
            'course_completions' => 0,
            'course_completion_rate' => null,
            'lessons_completed' => 0,
            'quiz_attempts' => 0,
            'quiz_average' => null,
            'assignment_submissions' => 0,
            'lms_engagement' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function activeStudentsCount(int $schoolId, array $filters): int
    {
        return StudentEnrollment::withoutGlobalScopes()
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->where('student_enrollments.school_id', $schoolId)
            ->whereNull('students.deleted_at')
            ->where('student_enrollments.status', 'active')
            ->when(! empty($filters['year_id']), fn (Builder $query) => $query->where('student_enrollments.academic_year_id', $filters['year_id']))
            ->when(! empty($filters['grade_id']), fn (Builder $query) => $query->where('student_enrollments.grade_level_id', $filters['grade_id']))
            ->when(! empty($filters['section_id']), fn (Builder $query) => $query->where('student_enrollments.section_id', $filters['section_id']))
            ->distinct()
            ->count('student_enrollments.student_id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, StudentEnrollment>
     */
    protected function studentEnrollmentMap(int $schoolId, array $filters): Collection
    {
        return StudentEnrollment::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->when(! empty($filters['year_id']), fn (Builder $query) => $query->where('academic_year_id', $filters['year_id']))
            ->when(! empty($filters['grade_id']), fn (Builder $query) => $query->where('grade_level_id', $filters['grade_id']))
            ->when(! empty($filters['section_id']), fn (Builder $query) => $query->where('section_id', $filters['section_id']))
            ->orderByDesc('enrolled_on')
            ->orderByDesc('id')
            ->get()
            ->unique('student_id')
            ->keyBy('student_id');
    }

    /**
     * Student ids matching year/grade/section filters, or null when unrestricted.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, int>|null
     */
    protected function scopedStudentIds(int $schoolId, array $filters): ?Collection
    {
        $hasStudentFilter = ! empty($filters['year_id'])
            || ! empty($filters['grade_id'])
            || ! empty($filters['section_id']);

        if (! $hasStudentFilter) {
            return null;
        }

        return StudentEnrollment::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->when(! empty($filters['year_id']), fn (Builder $query) => $query->where('academic_year_id', $filters['year_id']))
            ->when(! empty($filters['grade_id']), fn (Builder $query) => $query->where('grade_level_id', $filters['grade_id']))
            ->when(! empty($filters['section_id']), fn (Builder $query) => $query->where('section_id', $filters['section_id']))
            ->pluck('student_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function attendanceQuery(int $schoolId, array $filters): Builder
    {
        return AttendanceRecord::withoutGlobalScopes()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->where('attendance_records.school_id', $schoolId)
            ->where('attendance_sessions.school_id', $schoolId)
            ->when(! empty($filters['year_id']), fn (Builder $query) => $query->where('attendance_sessions.academic_year_id', $filters['year_id']))
            ->when(! empty($filters['term_id']), fn (Builder $query) => $query->where('attendance_sessions.academic_term_id', $filters['term_id']))
            ->when(! empty($filters['grade_id']), fn (Builder $query) => $query->where('attendance_sessions.grade_level_id', $filters['grade_id']))
            ->when(! empty($filters['section_id']), fn (Builder $query) => $query->where('attendance_sessions.section_id', $filters['section_id']))
            ->when(! empty($filters['subject_id']), fn (Builder $query) => $query->where('attendance_sessions.subject_id', $filters['subject_id']));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{present: int, late: int, absent: int, excused: int, total: int, attendance_records: int, attendance_rate: ?float, absence_rate: ?float}
     */
    protected function attendanceMetrics(int $schoolId, array $filters): array
    {
        $row = $this->attendanceQuery($schoolId, $filters)
            ->selectRaw("COUNT(*) as total,
                COALESCE(SUM(CASE WHEN attendance_records.status = 'present' THEN 1 ELSE 0 END), 0) as present,
                COALESCE(SUM(CASE WHEN attendance_records.status = 'late' THEN 1 ELSE 0 END), 0) as late,
                COALESCE(SUM(CASE WHEN attendance_records.status = 'absent' THEN 1 ELSE 0 END), 0) as absent,
                COALESCE(SUM(CASE WHEN attendance_records.status = 'excused' THEN 1 ELSE 0 END), 0) as excused")
            ->first();

        return $this->attendanceMetricsFromRow($row);
    }

    /**
     * @return array{present: int, late: int, absent: int, excused: int, total: int, attendance_records: int, attendance_rate: ?float, absence_rate: ?float}
     */
    protected function attendanceMetricsFromRow(mixed $row): array
    {
        $present = (int) ($row->present ?? 0);
        $late = (int) ($row->late ?? 0);
        $absent = (int) ($row->absent ?? 0);
        $excused = (int) ($row->excused ?? 0);
        $total = (int) ($row->total ?? 0);

        return [
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'excused' => $excused,
            'total' => $total,
            'attendance_records' => $total,
            'attendance_rate' => $total > 0 ? round(($present + $late) / $total * 100, 1) : null,
            'absence_rate' => $total > 0 ? round($absent / $total * 100, 1) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function attendanceGroupsBy(int $schoolId, array $filters, string $dimension): Collection
    {
        $column = match ($dimension) {
            'grade' => 'attendance_sessions.grade_level_id',
            'section' => 'attendance_sessions.section_id',
            'subject' => 'attendance_sessions.subject_id',
            default => 'attendance_sessions.grade_level_id',
        };

        return $this->attendanceQuery($schoolId, $filters)
            ->selectRaw("{$column} as dim_id,
                COUNT(*) as total,
                COALESCE(SUM(CASE WHEN attendance_records.status = 'present' THEN 1 ELSE 0 END), 0) as present,
                COALESCE(SUM(CASE WHEN attendance_records.status = 'late' THEN 1 ELSE 0 END), 0) as late,
                COALESCE(SUM(CASE WHEN attendance_records.status = 'absent' THEN 1 ELSE 0 END), 0) as absent,
                COALESCE(SUM(CASE WHEN attendance_records.status = 'excused' THEN 1 ELSE 0 END), 0) as excused")
            ->groupBy($column)
            ->get()
            ->keyBy(fn ($row) => (int) ($row->dim_id ?? 0));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function examQuery(int $schoolId, array $filters): Builder
    {
        return ExamMark::withoutGlobalScopes()
            ->join('exams', 'exams.id', '=', 'exam_marks.exam_id')
            ->where('exam_marks.school_id', $schoolId)
            ->where('exams.school_id', $schoolId)
            ->whereNotNull('exams.published_at')
            ->where('exam_marks.is_absent', false)
            ->whereNotNull('exam_marks.marks_obtained')
            ->when(! empty($filters['year_id']), fn (Builder $query) => $query->where('exams.academic_year_id', $filters['year_id']))
            ->when(! empty($filters['term_id']), fn (Builder $query) => $query->where('exams.academic_term_id', $filters['term_id']))
            ->when(! empty($filters['grade_id']), fn (Builder $query) => $query->where('exams.grade_level_id', $filters['grade_id']))
            ->when(! empty($filters['section_id']), fn (Builder $query) => $query->where('exams.section_id', $filters['section_id']))
            ->when(! empty($filters['subject_id']), fn (Builder $query) => $query->where('exams.subject_id', $filters['subject_id']));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function examMetrics(int $schoolId, array $filters): array
    {
        $row = $this->examQuery($schoolId, $filters)
            ->selectRaw('COUNT(exam_marks.id) as marks_count,
                COUNT(DISTINCT exams.id) as exams_count,
                COALESCE(SUM(exam_marks.marks_obtained), 0) as obtained,
                COALESCE(SUM(exams.max_marks), 0) as maximum,
                COALESCE(SUM(CASE WHEN exam_marks.marks_obtained >= exams.pass_marks THEN 1 ELSE 0 END), 0) as passed')
            ->first();

        return $this->examMetricsFromRow($row);
    }

    /**
     * @return array<string, mixed>
     */
    protected function examMetricsFromRow(mixed $row): array
    {
        $marks = (int) ($row->marks_count ?? 0);
        $obtained = (float) ($row->obtained ?? 0);
        $maximum = (float) ($row->maximum ?? 0);
        $passed = (int) ($row->passed ?? 0);

        return [
            'exams' => (int) ($row->exams_count ?? 0),
            'exam_marks' => $marks,
            'exam_obtained' => round($obtained, 2),
            'exam_maximum' => round($maximum, 2),
            'exam_passed' => $passed,
            'exam_average' => $maximum > 0 ? round($obtained / $maximum * 100, 1) : null,
            'exam_pass_rate' => $marks > 0 ? round($passed / $marks * 100, 1) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function examGroupsBy(int $schoolId, array $filters, string $dimension): Collection
    {
        $column = match ($dimension) {
            'grade' => 'exams.grade_level_id',
            'section' => 'exams.section_id',
            'subject' => 'exams.subject_id',
            default => 'exams.grade_level_id',
        };

        return $this->examQuery($schoolId, $filters)
            ->selectRaw("{$column} as dim_id,
                COUNT(exam_marks.id) as marks_count,
                COUNT(DISTINCT exams.id) as exams_count,
                COALESCE(SUM(exam_marks.marks_obtained), 0) as obtained,
                COALESCE(SUM(exams.max_marks), 0) as maximum,
                COALESCE(SUM(CASE WHEN exam_marks.marks_obtained >= exams.pass_marks THEN 1 ELSE 0 END), 0) as passed")
            ->groupBy($column)
            ->get()
            ->keyBy(fn ($row) => (int) ($row->dim_id ?? 0));
    }

    /**
     * @param  Collection<int, int>|null  $studentIds
     * @return Collection<int, PromotionRecord>
     */
    protected function promotionRecords(int $schoolId, ?int $yearId, ?int $gradeId, ?Collection $studentIds): Collection
    {
        return PromotionRecord::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->when($yearId, fn (Builder $query) => $query->where('academic_year_id', $yearId))
            ->when($gradeId, fn (Builder $query) => $query->where('from_grade_level_id', $gradeId))
            ->when($studentIds !== null, fn (Builder $query) => $query->whereIn('student_id', $studentIds->all()))
            ->get(['student_id', 'academic_year_id', 'from_grade_level_id', 'decision']);
    }

    /**
     * @param  Collection<int, PromotionRecord>  $records
     * @return array{promotion_records: int, promotions: int, repeats: int, graduates: int, promotion_rate: ?float}
     */
    protected function promotionMetrics(Collection $records): array
    {
        $promotions = $records->where('decision', 'promote')->count();
        $repeats = $records->where('decision', 'repeat')->count();
        $graduates = $records->where('decision', 'graduate')->count();
        $total = $records->count();

        return [
            'promotion_records' => $total,
            'promotions' => $promotions,
            'repeats' => $repeats,
            'graduates' => $graduates,
            'promotion_rate' => $total > 0 ? round(($promotions + $graduates) / $total * 100, 1) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, int>|null  $studentIds
     */
    protected function enrollmentQuery(int $schoolId, array $filters, ?Collection $studentIds): Builder
    {
        $from = filled($filters['from'] ?? null) ? $filters['from'].' 00:00:00' : null;
        $to = filled($filters['to'] ?? null) ? $filters['to'].' 23:59:59' : null;

        return CourseEnrollment::withoutGlobalScopes()
            ->join('courses', 'courses.id', '=', 'course_enrollments.course_id')
            ->where('course_enrollments.school_id', $schoolId)
            ->where('courses.school_id', $schoolId)
            ->when(! empty($filters['subject_id']), fn (Builder $query) => $query->where('courses.subject_id', $filters['subject_id']))
            ->when($studentIds !== null, fn (Builder $query) => $query->whereIn('course_enrollments.student_id', $studentIds->all()))
            ->when($from !== null && $to !== null, function (Builder $query) use ($from, $to): void {
                $query->where(function (Builder $inner) use ($from, $to): void {
                    $inner->whereBetween('course_enrollments.enrolled_at', [$from, $to])
                        ->orWhere(function (Builder $fallback) use ($from, $to): void {
                            $fallback->whereNull('course_enrollments.enrolled_at')
                                ->whereBetween('course_enrollments.created_at', [$from, $to]);
                        });
                });
            });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, int>|null  $studentIds
     */
    protected function lessonProgressQuery(int $schoolId, array $filters, ?Collection $studentIds): Builder
    {
        $from = filled($filters['from'] ?? null) ? $filters['from'].' 00:00:00' : null;
        $to = filled($filters['to'] ?? null) ? $filters['to'].' 23:59:59' : null;

        return LessonProgress::withoutGlobalScopes()
            ->join('lessons', 'lessons.id', '=', 'lesson_progress.lesson_id')
            ->join('courses', 'courses.id', '=', 'lessons.course_id')
            ->where('lesson_progress.school_id', $schoolId)
            ->where('lessons.school_id', $schoolId)
            ->where('courses.school_id', $schoolId)
            ->where('lesson_progress.is_completed', true)
            ->when(! empty($filters['subject_id']), fn (Builder $query) => $query->where('courses.subject_id', $filters['subject_id']))
            ->when($studentIds !== null, fn (Builder $query) => $query->whereIn('lesson_progress.student_id', $studentIds->all()))
            ->when($from !== null && $to !== null, fn (Builder $query) => $query->whereRaw(
                'COALESCE(lesson_progress.completed_at, lesson_progress.updated_at, lesson_progress.created_at) BETWEEN ? AND ?',
                [$from, $to],
            ));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, int>|null  $studentIds
     */
    protected function quizAttemptQuery(int $schoolId, array $filters, ?Collection $studentIds): Builder
    {
        $from = filled($filters['from'] ?? null) ? $filters['from'].' 00:00:00' : null;
        $to = filled($filters['to'] ?? null) ? $filters['to'].' 23:59:59' : null;

        return QuizAttempt::withoutGlobalScopes()
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->join('courses', 'courses.id', '=', 'quizzes.course_id')
            ->where('quiz_attempts.school_id', $schoolId)
            ->where('quizzes.school_id', $schoolId)
            ->where('courses.school_id', $schoolId)
            ->whereNotNull('quiz_attempts.score')
            ->whereNotNull('quiz_attempts.max_score')
            ->where('quiz_attempts.max_score', '>', 0)
            ->when(! empty($filters['subject_id']), fn (Builder $query) => $query->where('courses.subject_id', $filters['subject_id']))
            ->when($studentIds !== null, fn (Builder $query) => $query->whereIn('quiz_attempts.student_id', $studentIds->all()))
            ->when($from !== null && $to !== null, fn (Builder $query) => $query->whereRaw(
                'COALESCE(quiz_attempts.submitted_at, quiz_attempts.started_at, quiz_attempts.created_at) BETWEEN ? AND ?',
                [$from, $to],
            ));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, int>|null  $studentIds
     */
    protected function assignmentSubmissionQuery(int $schoolId, array $filters, ?Collection $studentIds): Builder
    {
        $from = filled($filters['from'] ?? null) ? $filters['from'].' 00:00:00' : null;
        $to = filled($filters['to'] ?? null) ? $filters['to'].' 23:59:59' : null;

        return AssignmentSubmission::withoutGlobalScopes()
            ->join('assignments', 'assignments.id', '=', 'assignment_submissions.assignment_id')
            ->join('courses', 'courses.id', '=', 'assignments.course_id')
            ->where('assignment_submissions.school_id', $schoolId)
            ->where('assignments.school_id', $schoolId)
            ->where('courses.school_id', $schoolId)
            ->when(! empty($filters['subject_id']), fn (Builder $query) => $query->where('courses.subject_id', $filters['subject_id']))
            ->when($studentIds !== null, fn (Builder $query) => $query->whereIn('assignment_submissions.student_id', $studentIds->all()))
            ->when($from !== null && $to !== null, fn (Builder $query) => $query->whereRaw(
                'COALESCE(assignment_submissions.submitted_at, assignment_submissions.created_at) BETWEEN ? AND ?',
                [$from, $to],
            ));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, int>|null  $studentIds
     * @return array<string, mixed>
     */
    protected function lmsSummary(int $schoolId, array $filters, ?Collection $studentIds): array
    {
        $enrollmentRow = $this->enrollmentQuery($schoolId, $filters, $studentIds)
            ->selectRaw("COUNT(*) as total,
                COALESCE(SUM(CASE WHEN course_enrollments.status = 'completed' OR course_enrollments.completed_at IS NOT NULL THEN 1 ELSE 0 END), 0) as completed,
                COALESCE(SUM(CASE WHEN course_enrollments.status = 'active' AND course_enrollments.completed_at IS NULL THEN 1 ELSE 0 END), 0) as active")
            ->first();

        $lessonsCompleted = (int) $this->lessonProgressQuery($schoolId, $filters, $studentIds)->count();

        $quizRow = $this->quizAttemptQuery($schoolId, $filters, $studentIds)
            ->selectRaw('COUNT(*) as attempts, AVG((quiz_attempts.score * 100.0) / quiz_attempts.max_score) as average')
            ->first();

        $submissions = (int) $this->assignmentSubmissionQuery($schoolId, $filters, $studentIds)->count();
        $enrollments = (int) ($enrollmentRow->total ?? 0);
        $completions = (int) ($enrollmentRow->completed ?? 0);
        $quizAttempts = (int) ($quizRow->attempts ?? 0);
        $quizAverage = $quizRow !== null && $quizRow->average !== null
            ? round((float) $quizRow->average, 1)
            : null;

        return [
            'lms_enrollments' => $enrollments,
            'lms_active_enrollments' => (int) ($enrollmentRow->active ?? 0),
            'course_completions' => $completions,
            'course_completion_rate' => $enrollments > 0 ? round($completions / $enrollments * 100, 1) : null,
            'lessons_completed' => $lessonsCompleted,
            'quiz_attempts' => $quizAttempts,
            'quiz_average' => $quizAverage,
            'assignment_submissions' => $submissions,
            'lms_engagement' => $enrollments + $lessonsCompleted + $quizAttempts + $submissions,
        ];
    }

    /**
     * Per-student LMS activity used to aggregate grade and section comparisons.
     *
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, int>|null  $studentIds
     * @return Collection<int, array<string, int>>
     */
    protected function lmsByStudent(int $schoolId, array $filters, ?Collection $studentIds): Collection
    {
        $rows = collect();

        $enrollments = $this->enrollmentQuery($schoolId, $filters, $studentIds)
            ->selectRaw("course_enrollments.student_id as student_id,
                COUNT(*) as enrollments,
                COALESCE(SUM(CASE WHEN course_enrollments.status = 'completed' OR course_enrollments.completed_at IS NOT NULL THEN 1 ELSE 0 END), 0) as completions")
            ->groupBy('course_enrollments.student_id')
            ->get();

        foreach ($enrollments as $row) {
            $rows->put((int) $row->student_id, [
                'enrollments' => (int) $row->enrollments,
                'completions' => (int) $row->completions,
                'lessons' => 0,
                'quizzes' => 0,
                'submissions' => 0,
            ]);
        }

        $lessons = $this->lessonProgressQuery($schoolId, $filters, $studentIds)
            ->selectRaw('lesson_progress.student_id as student_id, COUNT(*) as total')
            ->groupBy('lesson_progress.student_id')
            ->get();

        foreach ($lessons as $row) {
            $studentId = (int) $row->student_id;
            $current = $rows->get($studentId, ['enrollments' => 0, 'completions' => 0, 'lessons' => 0, 'quizzes' => 0, 'submissions' => 0]);
            $current['lessons'] = (int) $row->total;
            $rows->put($studentId, $current);
        }

        $quizzes = $this->quizAttemptQuery($schoolId, $filters, $studentIds)
            ->selectRaw('quiz_attempts.student_id as student_id, COUNT(*) as total')
            ->groupBy('quiz_attempts.student_id')
            ->get();

        foreach ($quizzes as $row) {
            $studentId = (int) $row->student_id;
            $current = $rows->get($studentId, ['enrollments' => 0, 'completions' => 0, 'lessons' => 0, 'quizzes' => 0, 'submissions' => 0]);
            $current['quizzes'] = (int) $row->total;
            $rows->put($studentId, $current);
        }

        $submissions = $this->assignmentSubmissionQuery($schoolId, $filters, $studentIds)
            ->selectRaw('assignment_submissions.student_id as student_id, COUNT(*) as total')
            ->groupBy('assignment_submissions.student_id')
            ->get();

        foreach ($submissions as $row) {
            $studentId = (int) $row->student_id;
            $current = $rows->get($studentId, ['enrollments' => 0, 'completions' => 0, 'lessons' => 0, 'quizzes' => 0, 'submissions' => 0]);
            $current['submissions'] = (int) $row->total;
            $rows->put($studentId, $current);
        }

        return $rows->map(fn (array $row) => [
            ...$row,
            'engagement' => $row['enrollments'] + $row['lessons'] + $row['quizzes'] + $row['submissions'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, int>|null  $studentIds
     * @return array<int, array<string, mixed>>
     */
    protected function lmsBySubject(int $schoolId, array $filters, ?Collection $studentIds): array
    {
        $results = [];

        $ensure = function (int $subjectId) use (&$results): void {
            $results[$subjectId] ??= [
                'lms_enrollments' => 0,
                'course_completions' => 0,
                'course_completion_rate' => null,
                'lessons_completed' => 0,
                'quiz_attempts' => 0,
                'assignment_submissions' => 0,
                'lms_engagement' => 0,
            ];
        };

        $enrollments = $this->enrollmentQuery($schoolId, $filters, $studentIds)
            ->selectRaw("courses.subject_id as subject_id,
                COUNT(*) as enrollments,
                COALESCE(SUM(CASE WHEN course_enrollments.status = 'completed' OR course_enrollments.completed_at IS NOT NULL THEN 1 ELSE 0 END), 0) as completions")
            ->groupBy('courses.subject_id')
            ->get();

        foreach ($enrollments as $row) {
            $subjectId = (int) ($row->subject_id ?? 0);
            $ensure($subjectId);
            $results[$subjectId]['lms_enrollments'] = (int) $row->enrollments;
            $results[$subjectId]['course_completions'] = (int) $row->completions;
            $results[$subjectId]['course_completion_rate'] = (int) $row->enrollments > 0
                ? round((int) $row->completions / (int) $row->enrollments * 100, 1)
                : null;
            $results[$subjectId]['lms_engagement'] += (int) $row->enrollments;
        }

        $lessons = $this->lessonProgressQuery($schoolId, $filters, $studentIds)
            ->selectRaw('courses.subject_id as subject_id, COUNT(*) as total')
            ->groupBy('courses.subject_id')
            ->get();

        foreach ($lessons as $row) {
            $subjectId = (int) ($row->subject_id ?? 0);
            $ensure($subjectId);
            $results[$subjectId]['lessons_completed'] = (int) $row->total;
            $results[$subjectId]['lms_engagement'] += (int) $row->total;
        }

        $quizzes = $this->quizAttemptQuery($schoolId, $filters, $studentIds)
            ->selectRaw('courses.subject_id as subject_id, COUNT(*) as total')
            ->groupBy('courses.subject_id')
            ->get();

        foreach ($quizzes as $row) {
            $subjectId = (int) ($row->subject_id ?? 0);
            $ensure($subjectId);
            $results[$subjectId]['quiz_attempts'] = (int) $row->total;
            $results[$subjectId]['lms_engagement'] += (int) $row->total;
        }

        $submissions = $this->assignmentSubmissionQuery($schoolId, $filters, $studentIds)
            ->selectRaw('courses.subject_id as subject_id, COUNT(*) as total')
            ->groupBy('courses.subject_id')
            ->get();

        foreach ($submissions as $row) {
            $subjectId = (int) ($row->subject_id ?? 0);
            $ensure($subjectId);
            $results[$subjectId]['assignment_submissions'] = (int) $row->total;
            $results[$subjectId]['lms_engagement'] += (int) $row->total;
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, int>|null  $studentIds
     * @return Collection<int, array<string, mixed>>
     */
    protected function lmsByCourse(int $schoolId, array $filters, ?Collection $studentIds): Collection
    {
        $courses = Course::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->when(! empty($filters['subject_id']), fn (Builder $query) => $query->where('subject_id', $filters['subject_id']))
            ->orderBy('title')
            ->get()
            ->keyBy('id');

        $rows = collect();

        foreach ($courses as $courseId => $course) {
            $rows->put((int) $courseId, [
                'course_id' => (int) $courseId,
                'course' => $course->title,
                'code' => $course->code,
                'enrollments' => 0,
                'completions' => 0,
                'course_completion_rate' => null,
                'lessons_completed' => 0,
                'quiz_attempts' => 0,
                'quiz_average' => null,
                'assignment_submissions' => 0,
                'lms_engagement' => 0,
            ]);
        }

        $enrollments = $this->enrollmentQuery($schoolId, $filters, $studentIds)
            ->selectRaw("courses.id as course_id,
                COUNT(*) as total,
                COALESCE(SUM(CASE WHEN course_enrollments.status = 'completed' OR course_enrollments.completed_at IS NOT NULL THEN 1 ELSE 0 END), 0) as completed")
            ->groupBy('courses.id')
            ->get();

        foreach ($enrollments as $row) {
            $this->updateCourseRow($rows, (int) $row->course_id, [
                'enrollments' => (int) $row->total,
                'completions' => (int) $row->completed,
            ]);
        }

        $lessons = $this->lessonProgressQuery($schoolId, $filters, $studentIds)
            ->selectRaw('courses.id as course_id, COUNT(*) as total')
            ->groupBy('courses.id')
            ->get();

        foreach ($lessons as $row) {
            $this->updateCourseRow($rows, (int) $row->course_id, ['lessons_completed' => (int) $row->total]);
        }

        $quizzes = $this->quizAttemptQuery($schoolId, $filters, $studentIds)
            ->selectRaw('courses.id as course_id, COUNT(*) as attempts, AVG((quiz_attempts.score * 100.0) / quiz_attempts.max_score) as average')
            ->groupBy('courses.id')
            ->get();

        foreach ($quizzes as $row) {
            $this->updateCourseRow($rows, (int) $row->course_id, [
                'quiz_attempts' => (int) $row->attempts,
                'quiz_average' => $row->average !== null ? round((float) $row->average, 1) : null,
            ]);
        }

        $submissions = $this->assignmentSubmissionQuery($schoolId, $filters, $studentIds)
            ->selectRaw('courses.id as course_id, COUNT(*) as total')
            ->groupBy('courses.id')
            ->get();

        foreach ($submissions as $row) {
            $this->updateCourseRow($rows, (int) $row->course_id, ['assignment_submissions' => (int) $row->total]);
        }

        return $rows
            ->map(function (array $row): array {
                $row['course_completion_rate'] = $row['enrollments'] > 0
                    ? round($row['completions'] / $row['enrollments'] * 100, 1)
                    : null;
                $row['lms_engagement'] = $row['enrollments']
                    + $row['lessons_completed']
                    + $row['quiz_attempts']
                    + $row['assignment_submissions'];

                return $row;
            })
            ->filter(fn (array $row) => $row['lms_engagement'] > 0 || $row['enrollments'] > 0)
            ->sortByDesc('lms_engagement')
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $values
     */
    protected function updateCourseRow(Collection $rows, int $courseId, array $values): void
    {
        if (! $rows->has($courseId)) {
            $rows->put($courseId, [
                'course_id' => $courseId,
                'course' => 'Unassigned course',
                'code' => '',
                'enrollments' => 0,
                'completions' => 0,
                'course_completion_rate' => null,
                'lessons_completed' => 0,
                'quiz_attempts' => 0,
                'quiz_average' => null,
                'assignment_submissions' => 0,
                'lms_engagement' => 0,
            ]);
        }

        $rows->put($courseId, array_merge($rows->get($courseId), $values));
    }

    /**
     * @param  array<string, mixed>  $baseFilters
     * @param  array<string, mixed>  $scope
     * @param  Collection<int, StudentEnrollment>  $studentMap
     * @param  Collection<int, int>|null  $studentIds
     * @return Collection<int, array<string, mixed>>
     */
    protected function gradeComparison(
        School $school,
        array $baseFilters,
        array $scope,
        Collection $studentMap,
        ?Collection $studentIds,
    ): Collection {
        $attendance = $this->attendanceGroupsBy($school->id, $baseFilters, 'grade');
        $exams = $this->examGroupsBy($school->id, $baseFilters, 'grade');
        $promotions = $scope['term'] !== null
            ? collect()
            : $this->promotionRecords(
                $school->id,
                $scope['year']?->id,
                null,
                $studentIds,
            )->groupBy('from_grade_level_id');
        $studentCounts = $this->activeStudentsCountsBy($school->id, $baseFilters, 'grade_level_id');
        $period = $this->periodDates($scope);
        $lms = $this->lmsByStudent($school->id, $this->lmsFilters($baseFilters, $period), $studentIds);

        $grades = $scope['grade'] !== null
            ? collect([$scope['grade']])
            : $scope['options']['grades'];

        return $grades->map(function (GradeLevel $grade) use ($attendance, $exams, $promotions, $studentCounts, $lms, $studentMap) {
            return array_merge(
                [
                    'id' => (int) $grade->id,
                    'label' => $grade->name,
                    'students' => (int) ($studentCounts[$grade->id] ?? 0),
                ],
                $this->attendanceMetricsFromRow($attendance->get((int) $grade->id)),
                $this->examMetricsFromRow($exams->get((int) $grade->id)),
                $this->promotionMetrics($promotions->get($grade->id, collect())),
                $this->lmsMetricsForDimension($lms, $studentMap, 'grade', (int) $grade->id),
            );
        })->values();
    }

    /**
     * @param  array<string, mixed>  $baseFilters
     * @param  array<string, mixed>  $scope
     * @param  Collection<int, StudentEnrollment>  $studentMap
     * @param  Collection<int, int>|null  $studentIds
     * @return Collection<int, array<string, mixed>>
     */
    protected function sectionComparison(
        School $school,
        array $baseFilters,
        array $scope,
        Collection $studentMap,
        ?Collection $studentIds,
    ): Collection {
        $attendance = $this->attendanceGroupsBy($school->id, $baseFilters, 'section');
        $exams = $this->examGroupsBy($school->id, $baseFilters, 'section');
        $promotions = $scope['term'] !== null
            ? collect()
            : $this->promotionRecords(
                $school->id,
                $scope['year']?->id,
                $scope['grade']?->id,
                $studentIds,
            );
        $studentCounts = $this->activeStudentsCountsBy($school->id, $baseFilters, 'section_id');
        $lms = $this->lmsByStudent($school->id, $this->lmsFilters($baseFilters, $this->periodDates($scope)), $studentIds);

        $sections = $scope['section'] !== null
            ? collect([$scope['section']])
            : $scope['options']['sections']->when(
                $scope['grade'] !== null,
                fn (Collection $items) => $items->filter(fn (Section $section) => (int) $section->grade_level_id === (int) $scope['grade']->id)->values(),
            );

        return $sections->map(function (Section $section) use ($attendance, $exams, $promotions, $studentCounts, $lms, $studentMap) {
            $sectionPromotions = $promotions
                ->filter(fn (PromotionRecord $record) => (int) ($studentMap->get($record->student_id)?->section_id ?? 0) === (int) $section->id);

            return array_merge(
                [
                    'id' => (int) $section->id,
                    'label' => trim(($section->gradeLevel?->name ?? 'Grade').' - '.$section->name),
                    'grade' => $section->gradeLevel?->name ?? 'Grade',
                    'section' => $section->name,
                    'students' => (int) ($studentCounts[$section->id] ?? 0),
                ],
                $this->attendanceMetricsFromRow($attendance->get((int) $section->id)),
                $this->examMetricsFromRow($exams->get((int) $section->id)),
                $this->promotionMetrics($sectionPromotions),
                $this->lmsMetricsForDimension($lms, $studentMap, 'section', (int) $section->id),
            );
        })->values();
    }

    /**
     * @param  array<string, mixed>  $baseFilters
     * @return array<int, int>
     */
    protected function activeStudentsCountsBy(int $schoolId, array $baseFilters, string $column): array
    {
        return StudentEnrollment::withoutGlobalScopes()
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->where('student_enrollments.school_id', $schoolId)
            ->whereNull('students.deleted_at')
            ->where('student_enrollments.status', 'active')
            ->when(! empty($baseFilters['year_id']), fn (Builder $query) => $query->where('student_enrollments.academic_year_id', $baseFilters['year_id']))
            ->when(! empty($baseFilters['grade_id']), fn (Builder $query) => $query->where('student_enrollments.grade_level_id', $baseFilters['grade_id']))
            ->when(! empty($baseFilters['section_id']), fn (Builder $query) => $query->where('student_enrollments.section_id', $baseFilters['section_id']))
            ->whereNotNull('student_enrollments.'.$column)
            ->selectRaw('student_enrollments.'.$column.' as dim_id, COUNT(DISTINCT student_enrollments.student_id) as students')
            ->groupBy('student_enrollments.'.$column)
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->dim_id => (int) $row->students])
            ->all();
    }

    /**
     * @param  Collection<int, array<string, int>>  $lmsByStudent
     * @param  Collection<int, StudentEnrollment>  $studentMap
     * @return array<string, mixed>
     */
    protected function lmsMetricsForDimension(Collection $lmsByStudent, Collection $studentMap, string $dimension, int $dimensionId): array
    {
        $studentIds = $studentMap
            ->filter(fn (StudentEnrollment $enrollment) => (int) ($dimension === 'grade' ? $enrollment->grade_level_id : $enrollment->section_id) === $dimensionId)
            ->keys();

        $enrollments = 0;
        $completions = 0;
        $lessons = 0;
        $quizzes = 0;
        $submissions = 0;
        $engagement = 0;

        foreach ($studentIds as $studentId) {
            $row = $lmsByStudent->get((int) $studentId);

            if (! is_array($row)) {
                continue;
            }

            $enrollments += (int) ($row['enrollments'] ?? 0);
            $completions += (int) ($row['completions'] ?? 0);
            $lessons += (int) ($row['lessons'] ?? 0);
            $quizzes += (int) ($row['quizzes'] ?? 0);
            $submissions += (int) ($row['submissions'] ?? 0);
            $engagement += (int) ($row['engagement'] ?? 0);
        }

        return [
            'lms_enrollments' => $enrollments,
            'course_completions' => $completions,
            'course_completion_rate' => $enrollments > 0 ? round($completions / $enrollments * 100, 1) : null,
            'lessons_completed' => $lessons,
            'quiz_attempts' => $quizzes,
            'assignment_submissions' => $submissions,
            'lms_engagement' => $engagement,
        ];
    }

    /**
     * @param  array<string, mixed>  $baseFilters
     * @param  array<string, mixed>  $scope
     * @param  Collection<int, int>|null  $studentIds
     * @return Collection<int, array<string, mixed>>
     */
    protected function subjectComparison(
        School $school,
        array $baseFilters,
        array $scope,
        ?Collection $studentIds,
    ): Collection {
        $attendance = $this->attendanceGroupsBy($school->id, $baseFilters, 'subject');
        $exams = $this->examGroupsBy($school->id, $baseFilters, 'subject');
        $lms = $this->lmsBySubject(
            $school->id,
            $this->lmsFilters($baseFilters, $this->periodDates($scope)),
            $studentIds,
        );

        $subjects = $scope['subject'] !== null
            ? collect([$scope['subject']])
            : $scope['options']['subjects'];
        $rows = collect();

        foreach ($subjects as $subject) {
            $rows->push(array_merge(
                [
                    'id' => (int) $subject->id,
                    'label' => $subject->name,
                ],
                $this->attendanceMetricsFromRow($attendance->get((int) $subject->id)),
                $this->examMetricsFromRow($exams->get((int) $subject->id)),
                $lms[(int) $subject->id] ?? [
                    'lms_enrollments' => 0,
                    'course_completions' => 0,
                    'course_completion_rate' => null,
                    'lessons_completed' => 0,
                    'quiz_attempts' => 0,
                    'assignment_submissions' => 0,
                    'lms_engagement' => 0,
                ],
            ));
        }

        if ($scope['subject'] === null && $attendance->has(0)) {
            $general = $this->attendanceMetricsFromRow($attendance->get(0));

            if ($general['attendance_records'] > 0) {
                $rows->push(array_merge(
                    [
                        'id' => 0,
                        'label' => 'General / homeroom',
                    ],
                    $general,
                    $this->examMetricsFromRow(null),
                    [
                        'lms_enrollments' => 0,
                        'course_completions' => 0,
                        'course_completion_rate' => null,
                        'lessons_completed' => 0,
                        'quiz_attempts' => 0,
                        'assignment_submissions' => 0,
                        'lms_engagement' => 0,
                    ],
                ));
            }
        }

        return $rows->values();
    }

    /**
     * @param  array<string, mixed>  $baseFilters
     * @param  array<string, mixed>  $scope
     * @return Collection<int, array<string, mixed>>
     */
    protected function periodComparison(School $school, array $baseFilters, array $scope): Collection
    {
        return $scope['periods']->map(function (array $period) use ($school, $baseFilters): array {
            $filters = [
                'year_id' => $period['year_id'],
                'term_id' => $period['term_id'],
                'grade_id' => $baseFilters['grade_id'] ?? null,
                'section_id' => $baseFilters['section_id'] ?? null,
                'subject_id' => $baseFilters['subject_id'] ?? null,
            ];
            $periodStudentFilters = [
                'year_id' => $period['year_id'],
                'grade_id' => $baseFilters['grade_id'] ?? null,
                'section_id' => $baseFilters['section_id'] ?? null,
            ];
            $studentIds = $this->scopedStudentIds($school->id, $periodStudentFilters);
            $lms = $this->lmsSummary(
                $school->id,
                [
                    'subject_id' => $baseFilters['subject_id'] ?? null,
                    'from' => $period['start'],
                    'to' => $period['end'],
                ],
                $studentIds,
            );

            $promotions = $period['includes_year_outcomes']
                ? $this->promotionMetrics($this->promotionRecords(
                    $school->id,
                    $period['year_id'],
                    $baseFilters['grade_id'] ?? null,
                    $studentIds,
                ))
                : [
                    'promotion_records' => 0,
                    'promotions' => 0,
                    'repeats' => 0,
                    'graduates' => 0,
                    'promotion_rate' => null,
                ];

            return array_merge(
                [
                    'key' => $period['key'],
                    'label' => $period['label'],
                    'year_id' => $period['year_id'],
                    'term_id' => $period['term_id'],
                    'start' => $period['start'],
                    'end' => $period['end'],
                    'students' => $this->activeStudentsCount($school->id, $periodStudentFilters),
                ],
                $this->attendanceMetrics($school->id, $filters),
                $this->examMetrics($school->id, $filters),
                $promotions,
                $lms,
            );
        })->sortBy(fn (array $row) => $row['start'] ?? '')->values();
    }

    /**
     * @param  array<string, mixed>  $baseFilters
     * @param  array{from: ?string, to: ?string}  $period
     * @param  Collection<int, int>|null  $studentIds
     * @return Collection<int, array<string, mixed>>
     */
    protected function courseComparison(School $school, array $baseFilters, array $period, ?Collection $studentIds): Collection
    {
        return $this->lmsByCourse(
            $school->id,
            $this->lmsFilters($baseFilters, $period),
            $studentIds,
        );
    }
}
