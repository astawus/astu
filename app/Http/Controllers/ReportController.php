<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\StudentEnrollment;
use App\Services\Analytics\AnalyticsSummaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public const EXPORTS = ['students', 'attendance', 'finance', 'results'];

    public function index(Request $request, AnalyticsSummaryService $summaries): View
    {
        $schoolId = $this->schoolId();

        $years = AcademicYear::query()->orderByDesc('start_date')->get();
        $year = $request->integer('academic_year_id')
            ? $years->firstWhere('id', $request->integer('academic_year_id'))
            : ($years->firstWhere('is_current', true) ?? $years->first());

        $summary = $summaries->reportSummary($schoolId, $year, $request->boolean('refresh'));

        return view('reports.index', array_merge($summary['data'], [
            'years' => $years,
            'year' => $year,
            'grades' => GradeLevel::query()->orderBy('level')->get(),
            'exports' => self::EXPORTS,
            'computedAt' => $summary['computed_at'],
            'computedAtDisplay' => Carbon::parse($summary['computed_at'])->format('d M Y H:i:s'),
            'cached' => $summary['cached'],
            'cacheTtl' => $summary['cache_ttl'],
            'cacheFailed' => $summary['cache_failed'],
        ]));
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
        $query = StudentEnrollment::query()
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->where('status', 'active')
            ->with(['student.guardians', 'gradeLevel', 'section'])
            ->orderBy('id');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Student number', 'Full name', 'Gender', 'Grade', 'Section', 'Guardian', 'Guardian phone', 'Verified', 'Status']);

            foreach ($query->lazy(500) as $enrollment) {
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
        $query = AttendanceRecord::query()
            ->with(['student', 'session.section.gradeLevel'])
            ->when($year, fn ($q) => $q->whereHas('session', fn ($inner) => $inner
                ->whereBetween('date', [$year->start_date, $year->end_date])));

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Grade', 'Section', 'Student number', 'Student', 'Status', 'Remarks']);

            foreach ($query->lazyByIdDesc(500) as $record) {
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
        $query = Invoice::query()
            ->with('student')
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->orderBy('invoice_number');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Invoice', 'Student number', 'Student', 'Category', 'Description', 'Amount', 'Paid', 'Balance', 'Status', 'Due date']);

            foreach ($query->lazy(500) as $invoice) {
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
        $query = ExamMark::query()
            ->with(['student', 'exam.subject', 'exam.section.gradeLevel'])
            ->when($year, fn ($q) => $q->whereHas('exam', fn ($inner) => $inner->where('academic_year_id', $year->id)));

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Student number', 'Student', 'Grade', 'Subject', 'Exam', 'Type', 'Marks', 'Maximum', 'Percent', 'Absent', 'Published']);

            foreach ($query->lazyByIdDesc(500) as $mark) {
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
