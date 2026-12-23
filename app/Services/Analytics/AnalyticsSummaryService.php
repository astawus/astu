<?php

namespace App\Services\Analytics;

use App\Models\AcademicYear;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Invoice;
use App\Models\LessonProgress;
use App\Models\Payment;
use App\Models\QuizAttempt;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\ResultService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class AnalyticsSummaryService
{
    public const CACHE_VERSION = 'v1';

    public const OVERVIEW_CACHE_VERSION = 'v1';

    public const REPORT_CACHE_VERSION = 'v1';

    public const VERSION_KEY = 'analytics.summary.version.school.%d';

    public function __construct(private ResultService $results) {}

    /**
     * Cached analytics dashboard aggregates with honest freshness metadata.
     *
     * @return array{data: array<string, mixed>, computed_at: string, cached: bool, cache_ttl: int, cache_failed: bool}
     */
    public function summary(int $schoolId, ?AcademicYear $year, bool $refresh = false): array
    {
        $ttl = max(0, (int) config('analytics.cache_ttl', 300));
        $compute = fn (): array => $this->compute($year);

        if ($ttl === 0) {
            return $this->live($compute);
        }

        return $this->cached(
            $this->cacheKey($schoolId, $year),
            $ttl,
            $compute,
            $refresh,
            ['byGrade', 'attendanceByMonth', 'subjectPerformance', 'finance', 'risk'],
        );
    }

    /**
     * Cached API analytics overview with honest freshness metadata.
     *
     * @return array{data: array<string, mixed>, computed_at: string, cached: bool, cache_ttl: int, cache_failed: bool}
     */
    public function overview(int $schoolId, ?AcademicYear $year, bool $refresh = false): array
    {
        $ttl = max(0, (int) config('analytics.cache_ttl', 300));
        $compute = fn (): array => $this->computeOverview($schoolId, $year);

        if ($ttl === 0) {
            return $this->live($compute);
        }

        return $this->cached($this->overviewCacheKey($schoolId, $year), $ttl, $compute, $refresh);
    }

    /**
     * Cached reports index summary with honest freshness metadata.
     *
     * @return array{data: array<string, mixed>, computed_at: string, cached: bool, cache_ttl: int, cache_failed: bool}
     */
    public function reportSummary(int $schoolId, ?AcademicYear $year, bool $refresh = false): array
    {
        $ttl = max(0, (int) config('analytics.cache_ttl', 300));
        $compute = fn (): array => $this->computeReport($year);

        if ($ttl === 0) {
            return $this->live($compute);
        }

        return $this->cached(
            $this->reportCacheKey($schoolId, $year),
            $ttl,
            $compute,
            $refresh,
            ['byGrade', 'statusTotals', 'attendance', 'subjectRows', 'finance'],
        );
    }

    /**
     * @param  callable(): array<string, mixed>  $compute
     * @return array{data: array<string, mixed>, computed_at: string, cached: bool, cache_ttl: int, cache_failed: bool}
     */
    protected function live(callable $compute): array
    {
        return [
            'data' => $compute(),
            'computed_at' => now()->toIso8601String(),
            'cached' => false,
            'cache_ttl' => 0,
            'cache_failed' => false,
        ];
    }

    /**
     * @param  callable(): array<string, mixed>  $compute
     * @param  array<int, string>  $collectionKeys  Top-level keys rehydrated as collections after a cache hit.
     * @return array{data: array<string, mixed>, computed_at: string, cached: bool, cache_ttl: int, cache_failed: bool}
     */
    protected function cached(string $key, int $ttl, callable $compute, bool $refresh, array $collectionKeys = []): array
    {
        $cacheFailed = false;

        if ($refresh) {
            try {
                Cache::forget($key);
            } catch (Throwable) {
                $cacheFailed = true;
            }
        }

        $cached = null;
        if (! $cacheFailed) {
            try {
                $cached = Cache::get($key);
            } catch (Throwable) {
                $cacheFailed = true;
            }
        }

        if (is_array($cached) && isset($cached['data'], $cached['computed_at']) && is_array($cached['data'])) {
            return [
                'data' => $this->hydrateCachedData($cached['data'], $collectionKeys),
                'computed_at' => (string) $cached['computed_at'],
                'cached' => true,
                'cache_ttl' => $ttl,
                'cache_failed' => false,
            ];
        }

        $computedAt = now()->toIso8601String();
        $data = $compute();

        if (! $cacheFailed) {
            try {
                Cache::put($key, ['data' => $this->cacheableData($data), 'computed_at' => $computedAt], $ttl);
            } catch (Throwable) {
                $cacheFailed = true;
            }
        }

        return [
            'data' => $data,
            'computed_at' => $computedAt,
            'cached' => false,
            'cache_ttl' => $ttl,
            'cache_failed' => $cacheFailed,
        ];
    }

    /**
     * Cache stores may disable PHP object unserialization, so cached payloads
     * must contain only arrays and scalars.
     */
    protected function cacheableData(mixed $value): mixed
    {
        if ($value instanceof Collection) {
            return $value->map(fn (mixed $item): mixed => $this->cacheableData($item))->all();
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->cacheableData($item), $value);
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $collectionKeys
     * @return array<string, mixed>
     */
    protected function hydrateCachedData(array $data, array $collectionKeys): array
    {
        foreach ($collectionKeys as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                $data[$key] = collect($data[$key]);
            }
        }

        return $data;
    }

    public function cacheKey(int $schoolId, ?AcademicYear $year): string
    {
        $yearPart = $year
            ? $year->id.'-'.($year->updated_at?->timestamp ?? '0')
            : 'none';

        return sprintf(
            'analytics.summary.%s.school.%d.year.%s.version.%s',
            self::CACHE_VERSION,
            $schoolId,
            $yearPart,
            $this->version($schoolId),
        );
    }

    public function overviewCacheKey(int $schoolId, ?AcademicYear $year): string
    {
        $yearPart = $year
            ? $year->id.'-'.($year->updated_at?->timestamp ?? '0')
            : 'none';

        return sprintf(
            'analytics.overview.%s.school.%d.year.%s.version.%s',
            self::OVERVIEW_CACHE_VERSION,
            $schoolId,
            $yearPart,
            $this->version($schoolId),
        );
    }

    public function reportCacheKey(int $schoolId, ?AcademicYear $year): string
    {
        $yearPart = $year
            ? $year->id.'-'.($year->updated_at?->timestamp ?? '0')
            : 'none';

        return sprintf(
            'reports.summary.%s.school.%d.year.%s.version.%s',
            self::REPORT_CACHE_VERSION,
            $schoolId,
            $yearPart,
            $this->version($schoolId),
        );
    }

    /**
     * Per-school cache generation. Bumping it invalidates every cached year for
     * the school without scanning or forgetting individual keys.
     */
    public function version(int $schoolId): string
    {
        try {
            $version = Cache::get($this->versionKey($schoolId));

            return is_scalar($version) && (string) $version !== '' ? (string) $version : '0';
        } catch (Throwable) {
            return '0';
        }
    }

    /**
     * Invalidate every cached analytics summary for one school.
     *
     * Cache failures are ignored: the TTL still expires stale entries and the
     * dashboard falls back to live computation when the store is unavailable.
     */
    public function invalidateSchool(int $schoolId): void
    {
        if (max(0, (int) config('analytics.cache_ttl', 300)) === 0) {
            return;
        }

        try {
            Cache::forever($this->versionKey($schoolId), (string) Str::uuid());
        } catch (Throwable) {
            // Cache store unavailable; keep serving live data via the TTL/fallback path.
        }
    }

    public function versionKey(int $schoolId): string
    {
        return sprintf(self::VERSION_KEY, $schoolId);
    }

    /**
     * @return array<string, mixed>
     */
    protected function compute(?AcademicYear $year): array
    {
        $enrollments = StudentEnrollment::query()
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->where('status', 'active')
            ->with(['student', 'gradeLevel', 'section'])
            ->get();

        $byGrade = $enrollments->groupBy(fn ($enrollment) => $enrollment->gradeLevel?->name ?? 'Unassigned')
            ->map(fn ($group, $grade) => [
                'grade' => $grade,
                'students' => $group->count(),
                'male' => $group->filter(fn ($e) => $e->student?->gender === 'male')->count(),
                'female' => $group->filter(fn ($e) => $e->student?->gender === 'female')->count(),
            ])->sortKeys()->values();

        $monthExpression = $this->monthExpression(AttendanceRecord::query()->getConnection()->getDriverName());

        $attendanceByMonth = AttendanceRecord::query()
            ->selectRaw($monthExpression.' as month, COUNT(*) as total, SUM(CASE WHEN attendance_records.status IN (\'present\', \'late\') THEN 1 ELSE 0 END) as present')
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->when($year, fn ($q) => $q->whereBetween('attendance_sessions.date', [$year->start_date, $year->end_date]))
            ->groupByRaw($monthExpression)
            ->orderByRaw($monthExpression)
            ->get()
            ->map(fn ($row) => [
                'month' => $row->month,
                'rate' => (int) $row->total > 0 ? round((int) $row->present / (int) $row->total * 100, 1) : null,
                'records' => (int) $row->total,
            ]);

        $subjectNames = Subject::query()->pluck('name', 'id');

        $subjectPerformance = ExamMark::query()
            ->selectRaw('exams.subject_id, AVG(exam_marks.marks_obtained / exams.max_marks * 100) as average, COUNT(*) as marks')
            ->join('exams', 'exams.id', '=', 'exam_marks.exam_id')
            ->whereNotNull('exams.published_at')
            ->where('exam_marks.is_absent', false)
            ->when($year, fn ($q) => $q->where('exams.academic_year_id', $year->id))
            ->groupBy('exams.subject_id')
            ->get()
            ->map(fn ($row) => [
                'subject' => $subjectNames[$row->subject_id] ?? 'Unknown',
                'average' => round((float) $row->average, 1),
                'marks' => (int) $row->marks,
            ])->sortByDesc('average')->values();

        $finance = Invoice::query()
            ->selectRaw('category, SUM(amount) as billed, SUM(amount_paid) as collected, SUM(balance) as outstanding')
            ->groupBy('category')
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'billed' => (float) $row->billed,
                'collected' => (float) $row->collected,
                'outstanding' => (float) $row->outstanding,
            ]);

        $lms = [
            'enrollments' => CourseEnrollment::query()->count(),
            'active' => CourseEnrollment::query()->where('status', 'active')->count(),
            'completed_lessons' => LessonProgress::query()->where('is_completed', true)->count(),
            'quiz_attempts' => QuizAttempt::query()->count(),
            'submissions' => AssignmentSubmission::query()->count(),
        ];

        $studentIds = $enrollments->pluck('student_id');
        $averages = $this->results->averagesForStudents($studentIds, $year?->id);
        $attendanceRates = $this->results->attendanceRatesForStudents($studentIds, $year);

        $risk = $enrollments
            ->map(function (StudentEnrollment $enrollment) use ($averages, $attendanceRates) {
                $student = $enrollment->student;

                if (! $student) {
                    return null;
                }

                $average = $averages[(int) $student->id] ?? null;
                $attendance = $attendanceRates[(int) $student->id] ?? null;

                if ($average === null && $attendance === null) {
                    return null;
                }

                $reasons = [];

                if ($average !== null && $average < 50) {
                    $reasons[] = 'Average below 50%';
                }

                if ($attendance !== null && $attendance < 75) {
                    $reasons[] = 'Attendance below 75%';
                }

                if ($reasons === []) {
                    return null;
                }

                return [
                    'student_id' => (int) $student->id,
                    'student_name' => $student->fullName(),
                    'student_number' => $student->student_number,
                    'grade' => $enrollment->gradeLevel?->name,
                    'section' => $enrollment->section?->name,
                    'average' => $average,
                    'attendance' => $attendance,
                    'reasons' => $reasons,
                ];
            })
            ->filter()
            ->sortBy('average')
            ->take(25)
            ->values();

        $indicators = [
            ['code' => 'enrollment_total', 'name' => 'Total active enrolment', 'value' => $enrollments->count(), 'unit' => 'students', 'definition' => 'Active student enrolments for the selected academic year.'],
            ['code' => 'gender_parity', 'name' => 'Gender parity index', 'value' => $this->genderParity($enrollments), 'unit' => 'ratio', 'definition' => 'Female enrolment divided by male enrolment. 1.00 indicates parity.'],
            ['code' => 'attendance_rate', 'name' => 'Average attendance rate', 'value' => $attendanceByMonth->count() > 0 ? round($attendanceByMonth->avg('rate'), 1) : null, 'unit' => 'percent', 'definition' => 'Present and late register entries as a share of all attendance records.'],
            ['code' => 'student_teacher_ratio', 'name' => 'Student–teacher ratio', 'value' => $this->studentTeacherRatio($enrollments->count()), 'unit' => 'ratio', 'definition' => 'Active students divided by active teachers.'],
            ['code' => 'collection_rate', 'name' => 'Fee collection rate', 'value' => $finance->sum('billed') > 0 ? round($finance->sum('collected') / $finance->sum('billed') * 100, 1) : null, 'unit' => 'percent', 'definition' => 'Verified payments as a share of total billed amounts.'],
        ];

        return compact('byGrade', 'attendanceByMonth', 'subjectPerformance', 'finance', 'lms', 'risk', 'indicators');
    }

    /**
     * @return array<string, mixed>
     */
    protected function computeOverview(int $schoolId, ?AcademicYear $year): array
    {
        $attendanceQuery = AttendanceRecord::query()->when($year, function ($query) use ($year) {
            $query->whereHas('session', fn ($session) => $session->whereBetween('date', [
                $year->start_date->toDateString(),
                $year->end_date->toDateString(),
            ]));
        });

        $attendanceTotal = (clone $attendanceQuery)->count();
        $attendancePresent = (clone $attendanceQuery)->whereIn('status', ['present', 'late'])->count();

        $finance = Invoice::query()
            ->selectRaw('category, SUM(amount) as billed, SUM(amount_paid) as collected, SUM(balance) as outstanding')
            ->groupBy('category')
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'billed' => round((float) $row->billed, 2),
                'collected' => round((float) $row->collected, 2),
                'outstanding' => round((float) $row->outstanding, 2),
            ])->values()->all();

        return [
            'school_id' => $schoolId,
            'academic_year' => $year ? [
                'id' => $year->id,
                'name' => $year->name,
            ] : null,
            'students' => [
                'active' => Student::query()->where('status', 'active')->count(),
                'total' => Student::query()->count(),
            ],
            'teachers' => [
                'active' => Teacher::query()->where('status', 'active')->count(),
            ],
            'attendance' => [
                'records' => $attendanceTotal,
                'present_or_late' => $attendancePresent,
                'rate' => $attendanceTotal > 0
                    ? round($attendancePresent / $attendanceTotal * 100, 2)
                    : null,
            ],
            'finance' => [
                'by_category' => $finance,
                'pending_payments' => [
                    'count' => Payment::query()->where('status', 'pending')->count(),
                    'amount' => round((float) Payment::query()->where('status', 'pending')->sum('amount'), 2),
                ],
                'verified_payments' => [
                    'count' => Payment::query()->where('status', 'verified')->count(),
                    'amount' => round((float) Payment::query()->where('status', 'verified')->sum('amount'), 2),
                ],
            ],
            'lms' => [
                'published_courses' => Course::query()->where('status', 'published')->count(),
                'enrollments' => CourseEnrollment::query()->count(),
            ],
            'exams' => [
                'total' => Exam::query()->count(),
                'published' => Exam::query()->whereNotNull('published_at')->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function computeReport(?AcademicYear $year): array
    {
        $enrollments = StudentEnrollment::query()
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->where('status', 'active')
            ->with(['student', 'gradeLevel'])
            ->get();

        $byGrade = $enrollments->groupBy(fn ($enrollment) => $enrollment->gradeLevel?->name ?? 'Unassigned')
            ->map(fn ($group, $grade) => [
                'grade' => $grade,
                'total' => $group->count(),
                'male' => $group->filter(fn ($e) => $e->student?->gender === 'male')->count(),
                'female' => $group->filter(fn ($e) => $e->student?->gender === 'female')->count(),
            ])->sortKeys()->values();

        $statusTotals = Student::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $attendance = AttendanceRecord::query()
            ->selectRaw('status, COUNT(*) as total')
            ->when($year, fn ($q) => $q->whereHas('session', fn ($inner) => $inner
                ->whereBetween('date', [$year->start_date, $year->end_date])))
            ->groupBy('status')
            ->pluck('total', 'status');

        $attendanceTotal = (int) $attendance->sum();

        $results = ExamMark::query()
            ->selectRaw('exams.subject_id, AVG(exam_marks.marks_obtained / exams.max_marks * 100) as average, COUNT(*) as entries')
            ->join('exams', 'exams.id', '=', 'exam_marks.exam_id')
            ->whereNotNull('exams.published_at')
            ->where('exam_marks.is_absent', false)
            ->when($year, fn ($q) => $q->where('exams.academic_year_id', $year->id))
            ->groupBy('exams.subject_id')
            ->get();

        $subjectNames = Subject::query()->pluck('name', 'id');

        $subjectRows = $results->map(fn ($row) => [
            'subject' => $subjectNames[$row->subject_id] ?? 'Unknown',
            'average' => round((float) $row->average, 1),
            'entries' => (int) $row->entries,
        ])->sortByDesc('average')->values();

        $finance = Invoice::query()
            ->selectRaw('category, COUNT(*) as invoices, SUM(amount) as billed, SUM(amount_paid) as collected, SUM(balance) as outstanding')
            ->groupBy('category')
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'invoices' => (int) $row->invoices,
                'billed' => (float) $row->billed,
                'collected' => (float) $row->collected,
                'outstanding' => (float) $row->outstanding,
            ])->values();

        return [
            'byGrade' => $byGrade,
            'statusTotals' => $statusTotals,
            'attendance' => $attendance,
            'attendanceRate' => $attendanceTotal > 0
                ? round(((int) ($attendance['present'] ?? 0) + (int) ($attendance['late'] ?? 0)) / $attendanceTotal * 100, 1)
                : null,
            'subjectRows' => $subjectRows,
            'finance' => $finance,
            'lms' => [
                'enrollments' => CourseEnrollment::query()->count(),
                'completed_lessons' => LessonProgress::query()->where('is_completed', true)->count(),
                'assignments' => AssignmentSubmission::query()->count(),
                'quiz_attempts' => QuizAttempt::query()->count(),
            ],
        ];
    }

    /**
     * Portable SQL expression that formats a date column as YYYY-MM.
     */
    protected function monthExpression(string $driver): string
    {
        return match ($driver) {
            'sqlite' => "strftime('%Y-%m', attendance_sessions.date)",
            'pgsql' => "TO_CHAR(attendance_sessions.date, 'YYYY-MM')",
            'sqlsrv' => 'CONVERT(char(7), attendance_sessions.date, 120)',
            default => 'DATE_FORMAT(attendance_sessions.date, "%Y-%m")',
        };
    }

    protected function genderParity($enrollments): ?float
    {
        $male = $enrollments->filter(fn ($e) => $e->student?->gender === 'male')->count();
        $female = $enrollments->filter(fn ($e) => $e->student?->gender === 'female')->count();

        if ($male === 0 || $female === 0) {
            return null;
        }

        return round($female / $male, 2);
    }

    protected function studentTeacherRatio(int $students): ?float
    {
        $teachers = Teacher::query()->where('status', 'active')->count();

        return $teachers > 0 ? round($students / $teachers, 1) : null;
    }
}
