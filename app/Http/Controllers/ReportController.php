<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\CourseEnrollment;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public const EXPORTS = ['students', 'attendance', 'finance', 'results'];

    public function index(Request $request): View
    {
        $this->schoolId();

        $years = AcademicYear::query()->orderByDesc('start_date')->get();
        $year = $request->integer('academic_year_id')
            ? $years->firstWhere('id', $request->integer('academic_year_id'))
            : ($years->firstWhere('is_current', true) ?? $years->first());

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
            ->get();

        return view('reports.index', [
            'years' => $years,
            'year' => $year,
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
            'grades' => GradeLevel::query()->orderBy('level')->get(),
            'exports' => self::EXPORTS,
        ]);
    }

    public function export(Request $request, string $type): StreamedResponse
    {
        $this->schoolId();

        abort_unless(in_array($type, self::EXPORTS, true), 404);

        $year = $request->integer('academic_year_id')
            ? AcademicYear::query()->find($request->integer('academic_year_id'))
            : AcademicYear::query()->where('is_current', true)->first();

        return match ($type) {
            'students' => $this->exportStudents($year),
            'attendance' => $this->exportAttendance($year),
            'finance' => $this->exportFinance($year),
            'results' => $this->exportResults($year),
        };
    }

    protected function exportStudents(?AcademicYear $year): StreamedResponse
    {
        $enrollments = StudentEnrollment::query()
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->where('status', 'active')
            ->with(['student.guardians', 'gradeLevel', 'section'])
            ->get();

        return response()->streamDownload(function () use ($enrollments) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Student number', 'Full name', 'Gender', 'Grade', 'Section', 'Guardian', 'Guardian phone', 'Verified', 'Status']);

            foreach ($enrollments as $enrollment) {
                $student = $enrollment->student;

                if (! $student) {
                    continue;
                }

                $guardian = $student->primaryGuardian();

                fputcsv($out, [
                    $student->student_number,
                    $student->fullName(),
                    $student->gender,
                    $enrollment->gradeLevel?->name,
                    $enrollment->section?->name,
                    $guardian?->full_name,
                    $guardian?->phone,
                    $guardian?->isVerified() ? 'yes' : 'no',
                    $student->status,
                ]);
            }

            fclose($out);
        }, 'students-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    protected function exportAttendance(?AcademicYear $year): StreamedResponse
    {
        $records = AttendanceRecord::query()
            ->with(['student', 'session.section.gradeLevel'])
            ->when($year, fn ($q) => $q->whereHas('session', fn ($inner) => $inner
                ->whereBetween('date', [$year->start_date, $year->end_date])))
            ->orderByDesc('id')
            ->get();

        return response()->streamDownload(function () use ($records) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Grade', 'Section', 'Student number', 'Student', 'Status', 'Remarks']);

            foreach ($records as $record) {
                fputcsv($out, [
                    $record->session?->date?->format('Y-m-d'),
                    $record->session?->section?->gradeLevel?->name,
                    $record->session?->section?->name,
                    $record->student?->student_number,
                    $record->student?->fullName(),
                    $record->status,
                    $record->remarks,
                ]);
            }

            fclose($out);
        }, 'attendance-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    protected function exportFinance(?AcademicYear $year): StreamedResponse
    {
        $invoices = Invoice::query()
            ->with('student')
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->orderBy('invoice_number')
            ->get();

        return response()->streamDownload(function () use ($invoices) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Invoice', 'Student number', 'Student', 'Category', 'Description', 'Amount', 'Paid', 'Balance', 'Status', 'Due date']);

            foreach ($invoices as $invoice) {
                fputcsv($out, [
                    $invoice->invoice_number,
                    $invoice->student?->student_number,
                    $invoice->student?->fullName(),
                    $invoice->category,
                    $invoice->description,
                    (float) $invoice->amount,
                    (float) $invoice->amount_paid,
                    (float) $invoice->balance,
                    $invoice->status,
                    $invoice->due_date?->format('Y-m-d'),
                ]);
            }

            fclose($out);
        }, 'finance-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    protected function exportResults(?AcademicYear $year): StreamedResponse
    {
        $marks = ExamMark::query()
            ->with(['student', 'exam.subject', 'exam.section.gradeLevel'])
            ->when($year, fn ($q) => $q->whereHas('exam', fn ($inner) => $inner->where('academic_year_id', $year->id)))
            ->orderByDesc('id')
            ->get();

        return response()->streamDownload(function () use ($marks) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Student number', 'Student', 'Grade', 'Subject', 'Exam', 'Type', 'Marks', 'Maximum', 'Percent', 'Absent', 'Published']);

            foreach ($marks as $mark) {
                $exam = $mark->exam;

                fputcsv($out, [
                    $mark->student?->student_number,
                    $mark->student?->fullName(),
                    $exam?->section?->gradeLevel?->name,
                    $exam?->subject?->name,
                    $exam?->title,
                    $exam?->type,
                    $mark->is_absent ? '' : (float) $mark->marks_obtained,
                    $exam ? (float) $exam->max_marks : '',
                    ! $mark->is_absent && $exam && (float) $exam->max_marks > 0
                        ? round((float) $mark->marks_obtained / (float) $exam->max_marks * 100, 1)
                        : '',
                    $mark->is_absent ? 'yes' : 'no',
                    $exam?->published_at?->format('Y-m-d H:i'),
                ]);
            }

            fclose($out);
        }, 'results-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }
}
