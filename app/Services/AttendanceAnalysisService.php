<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\School;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

class AttendanceAnalysisService
{
    public const PERIODS = [
        'daily' => 'Daily',
        'weekly' => 'Weekly',
        'monthly' => 'Monthly',
        'term' => 'Term',
        'annual' => 'Annual',
        'custom' => 'Custom range',
    ];

    public const DEFAULT_MIN_RATE = 75.0;

    public const DEFAULT_ABSENCE_RATE = 20.0;

    public const DEFAULT_CONSECUTIVE_ABSENCES = 3;

    /**
     * Resolve the report period and inclusive date range for the selected filters.
     *
     * @param  array<string, mixed>  $input
     * @return array{period: string, from: string, to: string, period_label: string, anchor: string}
     */
    public function resolvePeriod(array $input, School $school): array
    {
        $requested = (string) ($input['period'] ?? '');
        $period = array_key_exists($requested, self::PERIODS)
            ? $requested
            : ((filled($input['from'] ?? null) || filled($input['to'] ?? null))
                ? 'custom'
                : (filled($input['date'] ?? null) ? 'daily' : 'monthly'));

        $anchor = $this->parseDate($input['date'] ?? null) ?? now()->startOfDay();

        $from = $anchor->copy();
        $to = $anchor->copy();
        $label = self::PERIODS[$period].' report';

        switch ($period) {
            case 'daily':
                $label = 'Daily report - '.$from->format('d M Y');
                break;

            case 'weekly':
                $from = $anchor->copy()->startOfWeek(Carbon::MONDAY);
                $to = $anchor->copy()->endOfWeek(Carbon::SUNDAY);
                $label = 'Weekly report - '.$from->format('d M Y').' to '.$to->format('d M Y');
                break;

            case 'monthly':
                $month = (string) ($input['month'] ?? '');

                if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1) {
                    $monthAnchor = Carbon::createFromFormat('!Y-m', $month);
                    $from = $monthAnchor->copy()->startOfMonth();
                    $to = $monthAnchor->copy()->endOfMonth();
                    $label = 'Monthly report - '.$from->format('F Y');
                } elseif (filled($input['month'] ?? null)) {
                    $from = $anchor->copy()->startOfMonth();
                    $to = $anchor->copy();
                    $label = 'Monthly report - '.$from->format('F Y');
                } else {
                    $from = $anchor->copy()->startOfMonth();
                    $to = $anchor->copy();
                    $label = 'Monthly report - '.$from->format('F Y');
                }
                break;

            case 'term':
                $term = $this->resolveTerm($input, $school);

                if ($term !== null) {
                    $from = $term->start_date->copy();
                    $to = $term->end_date->copy();
                    $label = 'Term report - '.$term->name;
                } else {
                    $from = $anchor->copy()->startOfMonth();
                    $to = $anchor->copy()->endOfMonth();
                    $label = 'Term report - no academic term configured (showing '.$from->format('F Y').')';
                }
                break;

            case 'annual':
                $year = $this->resolveYear($input, $school);

                if ($year !== null) {
                    $from = $year->start_date->copy();
                    $to = $year->end_date->copy();
                    $label = 'Annual report - '.$year->name;
                } else {
                    $from = $anchor->copy()->startOfMonth();
                    $to = $anchor->copy()->endOfMonth();
                    $label = 'Annual report - no academic year configured (showing '.$from->format('F Y').')';
                }
                break;

            case 'custom':
                $from = $this->parseDate($input['from'] ?? null) ?? $anchor->copy()->startOfMonth();
                $to = $this->parseDate($input['to'] ?? null) ?? $anchor->copy();
                $label = 'Custom range - '.$from->format('d M Y').' to '.$to->format('d M Y');
                break;
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
            if ($period === 'custom') {
                $label = 'Custom range - '.$from->format('d M Y').' to '.$to->format('d M Y');
            }
        }

        return [
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'period_label' => $label,
            'anchor' => $anchor->toDateString(),
        ];
    }

    /**
     * Configurable follow-up thresholds for a school.
     *
     * @return array{min_rate: float, absence_rate: float, consecutive_absences: int}
     */
    public function thresholds(School|int|null $school): array
    {
        $model = $school instanceof School
            ? $school
            : ($school ? School::query()->find($school) : null);

        $minRate = $model?->setting('attendance_followup_min_rate', self::DEFAULT_MIN_RATE);
        $absenceRate = $model?->setting('attendance_followup_absence_rate', self::DEFAULT_ABSENCE_RATE);
        $consecutive = $model?->setting('attendance_followup_consecutive_absences', self::DEFAULT_CONSECUTIVE_ABSENCES);

        return [
            'min_rate' => is_numeric($minRate) ? max(0.0, min(100.0, (float) $minRate)) : self::DEFAULT_MIN_RATE,
            'absence_rate' => is_numeric($absenceRate) ? max(0.0, min(100.0, (float) $absenceRate)) : self::DEFAULT_ABSENCE_RATE,
            'consecutive_absences' => is_numeric($consecutive) ? max(0, (int) $consecutive) : self::DEFAULT_CONSECUTIVE_ABSENCES,
        ];
    }

    /**
     * Evaluate whether a student requires follow-up based on the school thresholds.
     *
     * @param  array{min_rate: float, absence_rate: float, consecutive_absences: int}  $thresholds
     * @return array{requires_followup: bool, reasons: array<int, string>}
     */
    public function followupEvaluation(?float $attendanceRate, ?float $absenceRate, int $consecutiveAbsences, array $thresholds): array
    {
        $reasons = [];

        if ($attendanceRate !== null && $attendanceRate < $thresholds['min_rate']) {
            $reasons[] = 'Attendance rate below '.$this->formatThreshold($thresholds['min_rate']).'%';
        }

        if ($absenceRate !== null && $absenceRate > $thresholds['absence_rate']) {
            $reasons[] = 'Absence rate above '.$this->formatThreshold($thresholds['absence_rate']).'%';
        }

        if ($thresholds['consecutive_absences'] > 0 && $consecutiveAbsences >= $thresholds['consecutive_absences']) {
            $reasons[] = $consecutiveAbsences.' consecutive absence day(s) (threshold '.$thresholds['consecutive_absences'].')';
        }

        return [
            'requires_followup' => $reasons !== [],
            'reasons' => $reasons,
        ];
    }

    /**
     * Attendance and absenteeism analysis for one school and date range.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function analyze(School $school, array $filters): array
    {
        $from = (string) $filters['from'];
        $to = (string) $filters['to'];
        $period = (string) ($filters['period'] ?? 'daily');
        $thresholds = $this->thresholds($school);

        $sessions = AttendanceSession::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->when(! empty($filters['grade_level_id']), fn ($q) => $q->where('grade_level_id', (int) $filters['grade_level_id']))
            ->when(! empty($filters['section_id']), fn ($q) => $q->where('section_id', (int) $filters['section_id']))
            ->when(! empty($filters['subject_id']), fn ($q) => $q->where('subject_id', (int) $filters['subject_id']))
            ->with(['subject', 'section.gradeLevel', 'gradeLevel'])
            ->get();

        $sessionsById = $sessions->keyBy('id');

        $records = $sessions->isEmpty()
            ? collect()
            : AttendanceRecord::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->whereIn('attendance_session_id', $sessions->pluck('id'))
                ->when(! empty($filters['student_id']), fn ($q) => $q->where('student_id', (int) $filters['student_id']))
                ->with(['student' => fn ($q) => $q->withoutGlobalScopes()])
                ->get()
                ->each(function (AttendanceRecord $record) use ($sessionsById): void {
                    $record->setRelation('session', $sessionsById->get($record->attendance_session_id));
                });

        $summary = $this->summarize($records);

        $byStudent = $records->groupBy('student_id')
            ->map(function (Collection $group) use ($thresholds) {
                $student = $group->first()->student;

                if (! $student) {
                    return null;
                }

                $counts = $this->statusCounts($group);
                $rate = $this->rateFor($counts);
                $absenceRate = $this->absenceRateFor($counts);
                $consecutive = $this->longestConsecutiveAbsences($this->dailyAbsenceStatuses($group));
                $evaluation = $this->followupEvaluation($rate, $absenceRate, $consecutive, $thresholds);

                return [
                    'student' => $student,
                    'total' => $counts['total'],
                    'present' => $counts['present'],
                    'late' => $counts['late'],
                    'absent' => $counts['absent'],
                    'excused' => $counts['excused'],
                    'rate' => $rate,
                    'absence_rate' => $absenceRate,
                    'consecutive_absences' => $consecutive,
                    'requires_followup' => $evaluation['requires_followup'],
                    'followup_reasons' => $evaluation['reasons'],
                ];
            })
            ->filter()
            ->sortBy(fn ($row) => [$row['rate'] ?? 101, $row['student']->last_name, $row['student']->first_name])
            ->values();

        $bySubject = $records
            ->groupBy(fn (AttendanceRecord $record) => $record->session?->subject_id ?? 0)
            ->map(function (Collection $group, $subjectId) {
                $subject = $group->first()->session?->subject;
                $counts = $this->statusCounts($group);

                return [
                    'subject_id' => (int) $subjectId > 0 ? (int) $subjectId : null,
                    'subject' => $subject?->name ?? 'General / homeroom',
                    'total' => $counts['total'],
                    'present' => $counts['present'],
                    'late' => $counts['late'],
                    'absent' => $counts['absent'],
                    'excused' => $counts['excused'],
                    'rate' => $this->rateFor($counts),
                    'absence_rate' => $this->absenceRateFor($counts),
                ];
            })
            ->sortByDesc(fn ($row) => $row['absence_rate'] ?? -1)
            ->values();

        $bySection = $records
            ->groupBy(fn (AttendanceRecord $record) => $record->session?->section_id ?? 0)
            ->map(function (Collection $group) {
                $session = $group->first()->session;
                $section = $session?->section;
                $counts = $this->statusCounts($group);

                return [
                    'section_id' => $session?->section_id,
                    'section' => $section?->name ?? 'Unassigned section',
                    'grade' => $section?->gradeLevel?->name ?? $session?->gradeLevel?->name ?? 'Unassigned grade',
                    'total' => $counts['total'],
                    'present' => $counts['present'],
                    'late' => $counts['late'],
                    'absent' => $counts['absent'],
                    'excused' => $counts['excused'],
                    'rate' => $this->rateFor($counts),
                    'absence_rate' => $this->absenceRateFor($counts),
                ];
            })
            ->sortByDesc(fn ($row) => $row['absence_rate'] ?? -1)
            ->values();

        $byGrade = $records
            ->groupBy(fn (AttendanceRecord $record) => $record->session?->grade_level_id ?? $record->session?->section?->grade_level_id ?? 0)
            ->map(function (Collection $group) {
                $session = $group->first()->session;
                $counts = $this->statusCounts($group);

                return [
                    'grade_level_id' => $session?->grade_level_id ?? $session?->section?->grade_level_id,
                    'grade' => $session?->gradeLevel?->name ?? $session?->section?->gradeLevel?->name ?? 'Unassigned grade',
                    'total' => $counts['total'],
                    'present' => $counts['present'],
                    'late' => $counts['late'],
                    'absent' => $counts['absent'],
                    'excused' => $counts['excused'],
                    'rate' => $this->rateFor($counts),
                    'absence_rate' => $this->absenceRateFor($counts),
                ];
            })
            ->sortByDesc(fn ($row) => $row['absence_rate'] ?? -1)
            ->values();

        $byDate = $records
            ->groupBy(fn (AttendanceRecord $record) => $record->session?->date?->format('Y-m-d'))
            ->filter()
            ->sortKeys()
            ->map(fn (Collection $group) => $this->rateFor($this->statusCounts($group)));

        $useMonthlyBuckets = in_array($period, ['term', 'annual'], true);
        $trendBuckets = $records
            ->groupBy(fn (AttendanceRecord $record) => $useMonthlyBuckets
                ? $record->session?->date?->format('Y-m')
                : $record->session?->date?->format('Y-m-d'))
            ->filter()
            ->sortKeys()
            ->map(function (Collection $group, string $key) use ($useMonthlyBuckets) {
                $counts = $this->statusCounts($group);

                return [
                    'key' => $key,
                    'label' => $useMonthlyBuckets
                        ? Carbon::parse($key.'-01')->format('M Y')
                        : Carbon::parse($key)->format('d M'),
                    'rate' => $this->rateFor($counts),
                    'absence_rate' => $this->absenceRateFor($counts),
                    'total' => $counts['total'],
                ];
            })
            ->values();

        return [
            'summary' => $summary,
            'byStudent' => $byStudent,
            'bySubject' => $bySubject,
            'bySection' => $bySection,
            'byGrade' => $byGrade,
            'byDate' => $byDate,
            'followups' => $byStudent->where('requires_followup', true)->values(),
            'trend' => [
                'labels' => $trendBuckets->pluck('label')->all(),
                'rates' => $trendBuckets->pluck('rate')->all(),
                'absence_rates' => $trendBuckets->pluck('absence_rate')->all(),
                'rows' => $trendBuckets,
            ],
            'thresholds' => $thresholds,
        ];
    }

    /**
     * Attendance summary and absence streak for one student (optionally scoped to a year/term).
     *
     * @return array<string, mixed>
     */
    public function studentAttendance(Student $student, ?AcademicYear $year = null, ?AcademicTerm $term = null): array
    {
        $records = AttendanceRecord::withoutGlobalScopes()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->where('attendance_records.student_id', $student->id)
            ->where('attendance_records.school_id', $student->school_id)
            ->where('attendance_sessions.school_id', $student->school_id)
            ->when($year, fn ($q) => $q->whereDate('attendance_sessions.date', '>=', $year->start_date->toDateString())
                ->whereDate('attendance_sessions.date', '<=', $year->end_date->toDateString()))
            ->when($term, fn ($q) => $q->whereDate('attendance_sessions.date', '>=', $term->start_date->toDateString())
                ->whereDate('attendance_sessions.date', '<=', $term->end_date->toDateString()))
            ->orderBy('attendance_sessions.date')
            ->orderBy('attendance_sessions.id')
            ->get([
                'attendance_records.status as status',
                'attendance_sessions.id as session_id',
                'attendance_sessions.academic_term_id as academic_term_id',
                'attendance_sessions.date as session_date',
            ]);

        $statuses = $records->pluck('status')->all();
        $consecutive = $this->longestConsecutiveAbsences($this->dailyAbsenceStatuses($records));
        $summary = $this->summarizeStatuses($statuses);
        $thresholds = $this->thresholds($student->school_id);
        $evaluation = $this->followupEvaluation($summary['rate'], $summary['absence_rate'], $consecutive, $thresholds);

        $byTerm = $records
            ->groupBy(fn ($record) => (int) ($record->academic_term_id ?? 0))
            ->map(fn (Collection $group) => $this->summarizeStatuses($group->pluck('status')->all()))
            ->all();

        return [
            'summary' => $summary,
            'consecutive_absences' => $consecutive,
            'by_term' => $byTerm,
            'thresholds' => $thresholds,
            'requires_followup' => $evaluation['requires_followup'],
            'followup_reasons' => $evaluation['reasons'],
        ];
    }

    /**
     * Multi-school attendance and absenteeism comparison for a date range.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function compareSchools(string $from, string $to): Collection
    {
        $schools = School::query()
            ->withCount(['students' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('name')
            ->get();

        $statusRows = AttendanceRecord::withoutGlobalScopes()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->whereDate('attendance_sessions.date', '>=', $from)
            ->whereDate('attendance_sessions.date', '<=', $to)
            ->whereColumn('attendance_sessions.school_id', 'attendance_records.school_id')
            ->selectRaw('attendance_sessions.school_id as school_id, attendance_records.status as status, COUNT(*) as total')
            ->groupBy('attendance_sessions.school_id', 'attendance_records.status')
            ->get()
            ->groupBy('school_id');

        $studentRows = AttendanceRecord::withoutGlobalScopes()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->whereDate('attendance_sessions.date', '>=', $from)
            ->whereDate('attendance_sessions.date', '<=', $to)
            ->whereColumn('attendance_sessions.school_id', 'attendance_records.school_id')
            ->selectRaw("attendance_sessions.school_id as school_id, attendance_records.student_id as student_id, COUNT(*) as total, SUM(CASE WHEN attendance_records.status IN ('present', 'late') THEN 1 ELSE 0 END) as present, SUM(CASE WHEN attendance_records.status = 'absent' THEN 1 ELSE 0 END) as absent")
            ->groupBy('attendance_sessions.school_id', 'attendance_records.student_id')
            ->get()
            ->groupBy('school_id');

        return $schools->map(function (School $school) use ($statusRows, $studentRows) {
            $counts = $statusRows->get($school->id, collect());

            $statusCounts = [
                'present' => (int) $counts->where('status', 'present')->sum('total'),
                'absent' => (int) $counts->where('status', 'absent')->sum('total'),
                'late' => (int) $counts->where('status', 'late')->sum('total'),
                'excused' => (int) $counts->where('status', 'excused')->sum('total'),
                'total' => (int) $counts->sum('total'),
            ];

            $rate = $this->rateFor($statusCounts);
            $absenceRate = $this->absenceRateFor($statusCounts);
            $thresholds = $this->thresholds($school);

            $flagged = $studentRows->get($school->id, collect())->filter(function ($row) use ($thresholds) {
                $total = (int) $row->total;

                if ($total <= 0) {
                    return false;
                }

                $studentRate = round((int) $row->present / $total * 100, 1);
                $studentAbsenceRate = round((int) $row->absent / $total * 100, 1);

                return $studentRate < $thresholds['min_rate'] || $studentAbsenceRate > $thresholds['absence_rate'];
            })->count();

            return [
                'school' => $school,
                'students' => $school->students_count,
                'records' => $statusCounts['total'],
                'present' => $statusCounts['present'],
                'late' => $statusCounts['late'],
                'absent' => $statusCounts['absent'],
                'excused' => $statusCounts['excused'],
                'rate' => $rate,
                'absence_rate' => $absenceRate,
                'students_flagged' => $flagged,
                'thresholds' => $thresholds,
            ];
        })->values();
    }

    public function longestConsecutiveAbsences(array $statuses): int
    {
        $longest = 0;
        $current = 0;

        foreach ($statuses as $status) {
            if ($status === 'absent') {
                $current++;
                $longest = max($longest, $current);
            } else {
                $current = 0;
            }
        }

        return $longest;
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $records
     * @return array{present: int, absent: int, late: int, excused: int, total: int, rate: float|null, absence_rate: float|null}
     */
    protected function summarize(Collection $records): array
    {
        $counts = $this->statusCounts($records);

        return [
            ...$counts,
            'rate' => $this->rateFor($counts),
            'absence_rate' => $this->absenceRateFor($counts),
        ];
    }

    /**
     * @param  array<int, string>  $statuses
     * @return array{present: int, absent: int, late: int, excused: int, total: int}
     */
    protected function summaryFromStatuses(array $statuses): array
    {
        $counts = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];

        foreach ($statuses as $status) {
            if (array_key_exists($status, $counts)) {
                $counts[$status]++;
            }
        }

        return [...$counts, 'total' => count($statuses)];
    }

    /**
     * @param  array<int, string>  $statuses
     * @return array{present: int, absent: int, late: int, excused: int, total: int, rate: float|null, absence_rate: float|null}
     */
    protected function summarizeStatuses(array $statuses): array
    {
        $counts = $this->summaryFromStatuses($statuses);

        return [
            ...$counts,
            'rate' => $this->rateFor($counts),
            'absence_rate' => $this->absenceRateFor($counts),
        ];
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $records
     * @return array{present: int, absent: int, late: int, excused: int, total: int}
     */
    protected function statusCounts(Collection $records): array
    {
        return [
            'present' => $records->where('status', 'present')->count(),
            'absent' => $records->where('status', 'absent')->count(),
            'late' => $records->where('status', 'late')->count(),
            'excused' => $records->where('status', 'excused')->count(),
            'total' => $records->count(),
        ];
    }

    /**
     * @param  array{present: int, absent: int, late: int, excused: int, total: int}  $counts
     */
    protected function rateFor(array $counts): ?float
    {
        return $counts['total'] > 0
            ? round(($counts['present'] + $counts['late']) / $counts['total'] * 100, 1)
            : null;
    }

    /**
     * @param  array{present: int, absent: int, late: int, excused: int, total: int}  $counts
     */
    protected function absenceRateFor(array $counts): ?float
    {
        return $counts['total'] > 0
            ? round($counts['absent'] / $counts['total'] * 100, 1)
            : null;
    }

    /**
     * Collapse each calendar day to one status for absence-streak calculations.
     *
     * @param  Collection<int, mixed>  $records
     * @return array<int, string>
     */
    protected function dailyAbsenceStatuses(Collection $records): array
    {
        return $records
            ->map(function ($record): array {
                if ($record instanceof AttendanceRecord) {
                    $rawDate = $record->getAttribute('session_date');

                    try {
                        $date = $rawDate !== null
                            ? Carbon::parse($rawDate)->toDateString()
                            : $record->session?->date?->toDateString();
                    } catch (Throwable) {
                        $date = null;
                    }

                    $sessionId = (int) ($record->getAttribute('session_id') ?? $record->attendance_session_id);
                    $status = (string) $record->status;
                } else {
                    $rawDate = $record->session_date ?? null;

                    try {
                        $date = $rawDate ? Carbon::parse($rawDate)->toDateString() : null;
                    } catch (Throwable) {
                        $date = null;
                    }

                    $sessionId = (int) ($record->session_id ?? 0);
                    $status = (string) $record->status;
                }

                return [
                    'date' => $date ?? 'unknown-'.$sessionId,
                    'session_id' => $sessionId,
                    'status' => $status,
                ];
            })
            ->sortBy(fn (array $row) => sprintf('%s|%010d', $row['date'], $row['session_id']))
            ->groupBy('date')
            ->map(fn (Collection $day) => $day->every(fn (array $row) => $row['status'] === 'absent') ? 'absent' : 'not_absent')
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    protected function resolveTerm(array $input, School $school): ?AcademicTerm
    {
        if (! empty($input['academic_term_id'])) {
            return AcademicTerm::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->findOrFail((int) $input['academic_term_id']);
        }

        $year = $this->resolveYear($input, $school);

        return AcademicTerm::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->orderByDesc('is_current')
            ->orderByDesc('start_date')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    protected function resolveYear(array $input, School $school): ?AcademicYear
    {
        if (! empty($input['academic_year_id'])) {
            return AcademicYear::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->findOrFail((int) $input['academic_year_id']);
        }

        return AcademicYear::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->orderByDesc('is_current')
            ->orderByDesc('start_date')
            ->first();
    }

    protected function parseDate(mixed $value): ?Carbon
    {
        if (! filled($value)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    protected function formatThreshold(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }
}
