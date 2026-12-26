<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\PromotionRecord;
use App\Models\Student;
use Illuminate\Support\Collection;

class StudentPerformanceMonitoringService
{
    public function __construct(
        private ResultService $results,
        private ParentPortalService $portal,
        private AttendanceAnalysisService $attendance,
    ) {}

    /**
     * Build the integrated monitoring dashboard data for one student.
     *
     * @return array<string, mixed>
     */
    public function dashboard(Student $student, ?AcademicYear $year = null): array
    {
        $schoolId = (int) $student->school_id;

        $student->loadMissing([
            'school',
            'activeEnrollment.gradeLevel',
            'activeEnrollment.section',
            'enrollments.academicYear',
            'enrollments.gradeLevel',
            'enrollments.section',
        ]);

        $years = AcademicYear::query()
            ->where('school_id', $schoolId)
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $year ??= $years->firstWhere('is_current', true) ?? $years->first();

        $terms = $year
            ? AcademicTerm::query()
                ->where('school_id', $schoolId)
                ->where('academic_year_id', $year->id)
                ->orderBy('sequence')
                ->orderBy('start_date')
                ->get()
            : collect();

        $annualSummary = $year
            ? $this->results->summary($student, $year->id)
            : $this->emptySummary();

        $termSummaries = $terms->mapWithKeys(fn (AcademicTerm $term) => [
            $term->id => $this->results->summary($student, $year->id, $term->id),
        ]);

        $attendanceYear = $this->attendance->studentAttendance($student, $year);

        $termRows = $terms->map(fn (AcademicTerm $term) => [
            'term' => $term,
            'summary' => $termSummaries[$term->id] ?? $this->emptySummary(),
            'attendance' => $attendanceYear['by_term'][$term->id] ?? null,
        ])->values();

        $history = $this->history($student, $years);
        $progression = $this->progression($student, $years);

        return [
            'student' => $student,
            'years' => $years,
            'year' => $year,
            'terms' => $terms,
            'annualSummary' => $annualSummary,
            'termSummaries' => $termSummaries,
            'termRows' => $termRows,
            'examRows' => $this->examRows($annualSummary),
            'attendanceYear' => $attendanceYear,
            'assignments' => $this->portal->assignments($student),
            'learning' => $this->portal->learning($student),
            'progression' => $progression,
            'history' => $history,
            'trend' => $this->trend($history),
        ];
    }

    /**
     * Flatten published examination scores from a result summary.
     *
     * @param  array<string, mixed>  $summary
     * @return array<int, array<string, mixed>>
     */
    protected function examRows(array $summary): array
    {
        $rows = [];

        foreach ($summary['rows'] ?? [] as $subjectRow) {
            foreach ($subjectRow['exams'] ?? [] as $exam) {
                $rows[] = [
                    'subject' => $subjectRow['subject_name'],
                    'title' => $exam['title'],
                    'type' => $exam['type'],
                    'date' => $exam['date'],
                    'marks' => $exam['marks'],
                    'max' => $exam['max'],
                    'percentage' => $exam['percentage'],
                    'absent' => $exam['absent'],
                ];
            }
        }

        usort($rows, function (array $a, array $b): int {
            $aDate = $a['date']?->toDateString() ?? '';
            $bDate = $b['date']?->toDateString() ?? '';

            return [$bDate, $b['subject'], $b['title']] <=> [$aDate, $a['subject'], $a['title']];
        });

        return $rows;
    }

    /**
     * Historical academic and attendance comparison across academic years and terms.
     *
     * @param  Collection<int, AcademicYear>  $years
     * @return Collection<int, array<string, mixed>>
     */
    protected function history(Student $student, Collection $years): Collection
    {
        $enrollmentYearIds = $student->enrollments->pluck('academic_year_id')->filter()->all();
        $promotions = PromotionRecord::query()
            ->where('student_id', $student->id)
            ->where('school_id', $student->school_id)
            ->get()
            ->keyBy('academic_year_id');

        return $years
            ->sortBy(fn (AcademicYear $year) => $year->start_date?->toDateString() ?? '')
            ->values()
            ->map(function (AcademicYear $year) use ($student, $promotions, $enrollmentYearIds) {
                $summary = $this->results->summary($student, $year->id);
                $attendance = $this->attendance->studentAttendance($student, $year);
                $terms = AcademicTerm::query()
                    ->where('school_id', $student->school_id)
                    ->where('academic_year_id', $year->id)
                    ->orderBy('sequence')
                    ->orderBy('start_date')
                    ->get();

                $termRows = $terms->map(function (AcademicTerm $term) use ($student, $year, $attendance) {
                    $termSummary = $this->results->summary($student, $year->id, $term->id);
                    $termAttendance = $attendance['by_term'][$term->id] ?? null;

                    return [
                        'term_id' => $term->id,
                        'name' => $term->name,
                        'average' => $termSummary['average'],
                        'grade' => $termSummary['grade'],
                        'subject_count' => count($termSummary['rows']),
                        'attendance_rate' => $termAttendance['rate'] ?? null,
                        'absence_rate' => $termAttendance['absence_rate'] ?? null,
                    ];
                })->values();

                $promotion = $promotions->get($year->id);

                return [
                    'year' => $year,
                    'average' => $summary['average'],
                    'grade' => $summary['grade'],
                    'subject_count' => count($summary['rows']),
                    'attendance_rate' => $attendance['summary']['rate'],
                    'absence_rate' => $attendance['summary']['absence_rate'],
                    'attendance_total' => $attendance['summary']['total'],
                    'absent_count' => $attendance['summary']['absent'],
                    'requires_followup' => $attendance['requires_followup'],
                    'promotion_decision' => $promotion?->decision,
                    'terms' => $termRows,
                    'has_data' => $summary['rows'] !== []
                        || $attendance['summary']['total'] > 0
                        || $promotion !== null
                        || in_array($year->id, $enrollmentYearIds, true),
                ];
            })
            ->filter(fn (array $row) => $row['has_data'])
            ->values();
    }

    /**
     * Chronological performance and attendance trend across historical terms/years.
     *
     * @param  Collection<int, array<string, mixed>>  $history
     * @return array{labels: array<int, string>, averages: array<int, float|null>, attendance_rates: array<int, float|null>, absence_rates: array<int, float|null>, rows: array<int, array<string, mixed>>}
     */
    protected function trend(Collection $history): array
    {
        $rows = [];

        foreach ($history as $yearRow) {
            $yearName = $yearRow['year']->name;
            $terms = $yearRow['terms'];

            if ($terms->isNotEmpty()) {
                foreach ($terms as $term) {
                    if ($term['average'] === null && $term['attendance_rate'] === null && $term['absence_rate'] === null) {
                        continue;
                    }

                    $rows[] = [
                        'label' => $yearName.' - '.$term['name'],
                        'average' => $term['average'],
                        'attendance_rate' => $term['attendance_rate'],
                        'absence_rate' => $term['absence_rate'],
                    ];
                }
            } elseif ($yearRow['average'] !== null || $yearRow['attendance_rate'] !== null) {
                $rows[] = [
                    'label' => $yearName,
                    'average' => $yearRow['average'],
                    'attendance_rate' => $yearRow['attendance_rate'],
                    'absence_rate' => $yearRow['absence_rate'],
                ];
            }
        }

        return [
            'labels' => array_column($rows, 'label'),
            'averages' => array_column($rows, 'average'),
            'attendance_rates' => array_column($rows, 'attendance_rate'),
            'absence_rates' => array_column($rows, 'absence_rate'),
            'rows' => $rows,
        ];
    }

    /**
     * Enrollment and promotion progression records for a student.
     *
     * @param  Collection<int, AcademicYear>  $years
     * @return array{enrollments: Collection<int, mixed>, promotions: Collection<int, array<string, mixed>>}
     */
    protected function progression(Student $student, Collection $years): array
    {
        $yearsById = $years->keyBy('id');

        $promotions = PromotionRecord::query()
            ->where('student_id', $student->id)
            ->where('school_id', $student->school_id)
            ->with(['fromGrade', 'toGrade'])
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (PromotionRecord $record) => [
                'record' => $record,
                'year' => $yearsById->get($record->academic_year_id),
            ])
            ->values();

        return [
            'enrollments' => $student->enrollments,
            'promotions' => $promotions,
        ];
    }

    /**
     * @return array{rows: array<int, mixed>, average: null, grade: null, total_obtained: float, total_maximum: float}
     */
    protected function emptySummary(): array
    {
        return [
            'rows' => [],
            'average' => null,
            'grade' => null,
            'total_obtained' => 0.0,
            'total_maximum' => 0.0,
        ];
    }
}
