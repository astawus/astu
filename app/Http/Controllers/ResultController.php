<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\PdfExport;
use App\Models\Section;
use App\Models\Student;
use App\Services\PdfExportService;
use App\Services\ResultService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ResultController extends Controller
{
    public function index(Request $request, ResultService $results): View
    {
        $this->schoolId();

        $years = AcademicYear::query()->orderByDesc('start_date')->get();
        $yearId = $request->integer('academic_year_id') ?: ($years->firstWhere('is_current', true)?->id ?? $years->first()?->id);
        $terms = $yearId ? AcademicTerm::query()->where('academic_year_id', $yearId)->orderBy('sequence')->get() : collect();
        $termId = $request->integer('academic_term_id') ?: null;

        $query = Student::query()
            ->where('status', 'active')
            ->with(['activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        if ($request->filled('grade_level_id')) {
            $query->whereHas('enrollments', fn ($q) => $q->where('grade_level_id', $request->integer('grade_level_id'))->where('status', 'active'));
        }

        if ($request->filled('section_id')) {
            $query->whereHas('enrollments', fn ($q) => $q->where('section_id', $request->integer('section_id'))->where('status', 'active'));
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('student_number', 'like', "%{$search}%");
            });
        }

        $students = $query->orderBy('last_name')->orderBy('first_name')->paginate(25)->withQueryString();

        $summaries = $students->getCollection()->mapWithKeys(fn (Student $student) => [
            $student->id => $results->summary($student, $yearId, $termId),
        ]);

        return view('results.index', compact(
            'students', 'summaries', 'years', 'terms', 'yearId', 'termId',
        ) + [
            'grades' => GradeLevel::query()->orderBy('level')->get(),
            'sections' => Section::query()->with('gradeLevel')->orderBy('name')->get(),
        ]);
    }

    public function student(Request $request, Student $student, ResultService $results, PdfExportService $exports): View
    {
        $this->ensureTenant($student);

        $student->load(['activeEnrollment.gradeLevel', 'activeEnrollment.section', 'school']);

        $years = AcademicYear::query()->orderByDesc('start_date')->get();
        $yearId = $request->integer('academic_year_id') ?: ($years->firstWhere('is_current', true)?->id ?? $years->first()?->id);
        $year = $years->firstWhere('id', $yearId);

        $terms = $year ? AcademicTerm::query()->where('academic_year_id', $year->id)->orderBy('sequence')->get() : collect();

        $termSummaries = $terms->mapWithKeys(fn (AcademicTerm $term) => [
            $term->id => $results->summary($student, $yearId, $term->id),
        ]);

        return view('results.student', [
            'student' => $student,
            'years' => $years,
            'year' => $year,
            'terms' => $terms,
            'annual' => $results->summary($student, $yearId),
            'termSummaries' => $termSummaries,
            'attendanceRate' => $results->attendanceRate($student, $year),
            'pdfExports' => $exports->recentFor($student, $request->user()),
        ]);
    }

    public function reportCard(Request $request, Student $student, ResultService $results, PdfExportService $exports): Response
    {
        $this->ensureTenant($student);

        $student->load(['activeEnrollment.gradeLevel', 'activeEnrollment.section', 'school']);

        ['year' => $year, 'term' => $term] = $exports->resolveReportParameters(
            $student,
            $request->integer('academic_year_id') ?: null,
            $request->integer('academic_term_id') ?: null,
        );

        $pdf = Pdf::loadView('results.pdf.report-card', $exports->reportCardData($student, $year, $term, $results))
            ->setPaper('a4');

        return $pdf->download('report-card-'.$student->student_number.'.pdf');
    }

    public function transcript(Request $request, Student $student, ResultService $results, PdfExportService $exports): Response
    {
        $this->ensureTenant($student);

        $student->load(['school', 'enrollments.gradeLevel', 'enrollments.academicYear']);

        $pdf = Pdf::loadView('results.pdf.transcript', $exports->transcriptData($student, $results))
            ->setPaper('a4');

        return $pdf->download('transcript-'.$student->student_number.'.pdf');
    }

    public function storePdfExport(Request $request, Student $student, PdfExportService $exports): RedirectResponse
    {
        $this->ensureTenant($student);

        $data = $request->validate([
            'type' => ['required', Rule::in(PdfExport::TYPES)],
            'academic_year_id' => ['nullable', 'integer'],
            'academic_term_id' => ['nullable', 'integer'],
        ]);

        $params = [];

        if ($data['type'] === PdfExport::TYPE_REPORT_CARD) {
            ['year' => $year, 'term' => $term] = $exports->resolveReportParameters(
                $student,
                isset($data['academic_year_id']) ? (int) $data['academic_year_id'] : null,
                isset($data['academic_term_id']) ? (int) $data['academic_term_id'] : null,
            );

            $params = [
                'academic_year_id' => $year?->id,
                'academic_term_id' => $term?->id,
            ];
        }

        $export = $exports->queue($student, $data['type'], $request->user(), $params);
        $export->refresh();

        $message = match ($export->status) {
            PdfExport::STATUS_COMPLETED => "{$export->typeLabel()} PDF generated. Download it from the PDF downloads panel below.",
            PdfExport::STATUS_FAILED => "{$export->typeLabel()} PDF generation failed. See the PDF downloads panel below for details.",
            default => "{$export->typeLabel()} PDF queued. Refresh this page to check status and download when ready.",
        };

        return redirect()
            ->route('results.student', array_filter([
                'student' => $student,
                'academic_year_id' => $params['academic_year_id'] ?? null,
            ]))
            ->with('success', $message);
    }
}
