<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\ExamMark;
use App\Models\GradingScale;
use App\Models\Student;
use App\Support\TenantContext;
use Illuminate\Support\Collection;

class ResultService
{
    /**
     * Published marks for a student, optionally limited to a year and term.
     *
     * @return Collection<int, ExamMark>
     */
    public function publishedMarks(Student $student, ?int $academicYearId = null, ?int $academicTermId = null): Collection
    {
        return ExamMark::withoutGlobalScopes()
            ->where('student_id', $student->id)
            ->whereHas('exam', function ($query) use ($academicYearId, $academicTermId) {
                $query->whereNotNull('published_at')
                    ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
                    ->when($academicTermId, fn ($q) => $q->where('academic_term_id', $academicTermId));
            })
            ->with(['exam.subject', 'exam.academicTerm', 'exam.academicYear'])
            ->get()
            ->sortBy(fn (ExamMark $mark) => $mark->exam?->exam_date?->toDateString() ?? '')
            ->values();
    }

    /**
     * Subject-level results with percentages and grades.
     *
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     average: float|null,
     *     grade: array|null,
     *     total_obtained: float,
     *     total_maximum: float
     * }
     */
    public function summary(Student $student, ?int $academicYearId = null, ?int $academicTermId = null): array
    {
        $marks = $this->publishedMarks($student, $academicYearId, $academicTermId);
        $scale = $this->gradingScale($student->school_id);

        $rows = [];
        $totalObtained = 0.0;
        $totalMaximum = 0.0;

        foreach ($marks->groupBy(fn (ExamMark $mark) => $mark->exam?->subject_id) as $subjectId => $subjectMarks) {
            $subject = $subjectMarks->first()->exam?->subject;
            $max = (float) $subjectMarks->sum(fn (ExamMark $mark) => (float) $mark->exam->max_marks);
            $obtained = (float) $subjectMarks->sum(fn (ExamMark $mark) => $mark->is_absent ? 0 : (float) $mark->marks_obtained);
            $percentage = $max > 0 ? round($obtained / $max * 100, 2) : null;

            $totalObtained += $obtained;
            $totalMaximum += $max;

            $rows[] = [
                'subject' => $subject,
                'subject_name' => $subject?->name ?? 'Unknown subject',
                'subject_code' => $subject?->code ?? '—',
                'credit' => $subject?->credit,
                'exams' => $subjectMarks->map(fn (ExamMark $mark) => [
                    'title' => $mark->exam->title,
                    'type' => $mark->exam->type,
                    'date' => $mark->exam->exam_date,
                    'marks' => $mark->is_absent ? null : (float) $mark->marks_obtained,
                    'absent' => (bool) $mark->is_absent,
                    'max' => (float) $mark->exam->max_marks,
                    'percentage' => (float) $mark->exam->max_marks > 0 && ! $mark->is_absent
                        ? round((float) $mark->marks_obtained / (float) $mark->exam->max_marks * 100, 1)
                        : null,
                ])->values()->all(),
                'obtained' => $obtained,
                'maximum' => $max,
                'percentage' => $percentage,
                'grade' => $percentage !== null ? $scale?->gradeFor($percentage) : null,
            ];
        }

        usort($rows, fn ($a, $b) => strcmp($a['subject_name'], $b['subject_name']));

        $average = $totalMaximum > 0 ? round($totalObtained / $totalMaximum * 100, 2) : null;

        return [
            'rows' => $rows,
            'average' => $average,
            'grade' => $average !== null ? $scale?->gradeFor($average) : null,
            'total_obtained' => round($totalObtained, 2),
            'total_maximum' => round($totalMaximum, 2),
        ];
    }

    public function averageFor(Student $student, ?int $academicYearId = null, ?int $academicTermId = null): ?float
    {
        return $this->averagesForStudents([$student->id], $academicYearId, $academicTermId)[(int) $student->id] ?? null;
    }

    /**
     * Published-result averages for many students in one aggregate query.
     *
     * @param  iterable<int, int>  $studentIds
     * @return array<int, float>
     */
    public function averagesForStudents(iterable $studentIds, ?int $academicYearId = null, ?int $academicTermId = null): array
    {
        $ids = collect($studentIds)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $tenant = app(TenantContext::class);

        return ExamMark::withoutGlobalScopes()
            ->join('exams', 'exams.id', '=', 'exam_marks.exam_id')
            ->whereIn('exam_marks.student_id', $ids)
            ->whereNotNull('exams.published_at')
            ->when($tenant->shouldScope(), fn ($q) => $q->where('exams.school_id', $tenant->id()))
            ->when($academicYearId, fn ($q) => $q->where('exams.academic_year_id', $academicYearId))
            ->when($academicTermId, fn ($q) => $q->where('exams.academic_term_id', $academicTermId))
            ->groupBy('exam_marks.student_id')
            ->selectRaw('exam_marks.student_id, SUM(CASE WHEN exam_marks.is_absent THEN 0 ELSE exam_marks.marks_obtained END) as obtained, SUM(exams.max_marks) as maximum')
            ->get()
            ->mapWithKeys(fn ($row) => [
                (int) $row->student_id => (float) $row->maximum > 0
                    ? round((float) $row->obtained / (float) $row->maximum * 100, 2)
                    : null,
            ])
            ->filter(fn ($average) => $average !== null)
            ->all();
    }

    /**
     * Attendance rate based on recorded register entries.
     */
    public function attendanceRate(Student $student, ?AcademicYear $year = null): ?float
    {
        return $this->attendanceRatesForStudents([$student->id], $year)[(int) $student->id] ?? null;
    }

    /**
     * Attendance rates for many students in one aggregate query.
     *
     * @param  iterable<int, int>  $studentIds
     * @return array<int, float>
     */
    public function attendanceRatesForStudents(iterable $studentIds, ?AcademicYear $year = null): array
    {
        $ids = collect($studentIds)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $tenant = app(TenantContext::class);

        return AttendanceRecord::withoutGlobalScopes()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->whereIn('attendance_records.student_id', $ids)
            ->when($tenant->shouldScope(), fn ($q) => $q->where('attendance_sessions.school_id', $tenant->id()))
            ->when($year, fn ($q) => $q->whereBetween('attendance_sessions.date', [$year->start_date, $year->end_date]))
            ->groupBy('attendance_records.student_id')
            ->selectRaw("attendance_records.student_id, COUNT(*) as total, SUM(CASE WHEN attendance_records.status IN ('present', 'late') THEN 1 ELSE 0 END) as present")
            ->get()
            ->mapWithKeys(fn ($row) => [
                (int) $row->student_id => (int) $row->total > 0
                    ? round((int) $row->present / (int) $row->total * 100, 2)
                    : null,
            ])
            ->filter(fn ($rate) => $rate !== null)
            ->all();
    }

    /**
     * Transcript-preparation roster rows for filtered active students.
     *
     * @param  iterable<int, Student>  $students
     * @return array<int, array<string, mixed>>
     */
    public function rosterRows(
        iterable $students,
        ?AcademicYear $year,
        ?AcademicTerm $term,
        ?int $academicYearId = null,
        ?int $academicTermId = null,
    ): array {
        $list = collect($students)
            ->filter(fn ($student) => $student instanceof Student)
            ->values();

        if ($list->isEmpty()) {
            return [];
        }

        $attendanceRates = $this->attendanceRatesForStudents(
            $list->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $year,
        );

        return $list->map(function (Student $student) use ($year, $term, $academicYearId, $academicTermId, $attendanceRates): array {
            $summary = $this->summary($student, $academicYearId, $academicTermId);
            $assessments = array_sum(array_map(
                fn (array $row): int => count($row['exams']),
                $summary['rows'],
            ));
            $ready = $summary['rows'] !== [] && $summary['average'] !== null;
            $enrollment = $student->activeEnrollment;

            return [
                'student_id' => (int) $student->id,
                'student_number' => $student->student_number,
                'student_name' => $student->fullName(),
                'gender' => $student->gender ? ucfirst((string) $student->gender) : null,
                'grade' => $enrollment?->gradeLevel?->name,
                'section' => $enrollment?->section?->name,
                'roll_number' => $enrollment?->roll_number,
                'academic_year' => $year?->name,
                'academic_term' => $term?->name ?? 'Full academic year',
                'subjects' => count($summary['rows']),
                'assessments' => $assessments,
                'obtained' => $summary['total_obtained'],
                'maximum' => $summary['total_maximum'],
                'average' => $summary['average'],
                'grade_label' => $summary['grade']['grade'] ?? null,
                'grade_remark' => $summary['grade']['remark'] ?? null,
                'attendance_rate' => $attendanceRates[(int) $student->id] ?? null,
                'transcript_ready' => $ready,
                'transcript_status' => $ready ? 'Ready' : 'No published results',
            ];
        })->all();
    }

    public function gradingScale(int $schoolId): ?GradingScale
    {
        return GradingScale::query()
            ->where('school_id', $schoolId)
            ->with('rules')
            ->orderByDesc('is_default')
            ->first();
    }

    public function currentYear(): ?AcademicYear
    {
        return AcademicYear::query()->where('is_current', true)->first();
    }

    public function currentTerm(): ?AcademicTerm
    {
        return AcademicTerm::query()->where('is_current', true)->first();
    }
}
