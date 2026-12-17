<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\ExamMark;
use App\Models\GradingScale;
use App\Models\Student;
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
        return $this->summary($student, $academicYearId, $academicTermId)['average'];
    }

    /**
     * Attendance rate based on recorded register entries.
     */
    public function attendanceRate(Student $student, ?AcademicYear $year = null): ?float
    {
        $records = AttendanceRecord::withoutGlobalScopes()
            ->where('student_id', $student->id)
            ->when($year, function ($query) use ($year) {
                $query->whereHas('session', fn ($q) => $q->whereBetween('date', [$year->start_date, $year->end_date]));
            })
            ->get();

        if ($records->isEmpty()) {
            return null;
        }

        $present = $records->whereIn('status', ['present', 'late'])->count();

        return round($present / $records->count() * 100, 2);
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
