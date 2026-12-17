<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\Section;
use App\Models\Student;
use App\Services\ResultService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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

    public function student(Request $request, Student $student, ResultService $results): View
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
        ]);
    }

    public function reportCard(Request $request, Student $student, ResultService $results): Response
    {
        $this->ensureTenant($student);

        $student->load(['activeEnrollment.gradeLevel', 'activeEnrollment.section', 'school']);

        $yearId = $request->integer('academic_year_id') ?: $results->currentYear()?->id;
        $termId = $request->integer('academic_term_id') ?: null;
        $year = $yearId ? AcademicYear::query()->find($yearId) : null;
        $term = $termId ? AcademicTerm::query()->find($termId) : null;

        $summary = $results->summary($student, $yearId, $termId);

        $pdf = Pdf::loadView('results.pdf.report-card', [
            'student' => $student,
            'school' => $student->school,
            'year' => $year,
            'term' => $term,
            'summary' => $summary,
            'attendanceRate' => $results->attendanceRate($student, $year),
            'generatedAt' => now(),
        ])->setPaper('a4');

        $name = 'report-card-'.$student->student_number.'.pdf';

        return $pdf->download($name);
    }

    public function transcript(Request $request, Student $student, ResultService $results): Response
    {
        $this->ensureTenant($student);

        $student->load(['school', 'enrollments.gradeLevel', 'enrollments.academicYear']);

        $years = AcademicYear::query()->orderBy('start_date')->get();

        $annual = $years->map(fn (AcademicYear $year) => [
            'year' => $year,
            'summary' => $results->summary($student, $year->id),
        ])->filter(fn ($row) => $row['summary']['rows'] !== [])->values();

        $pdf = Pdf::loadView('results.pdf.transcript', [
            'student' => $student,
            'school' => $student->school,
            'annual' => $annual,
            'generatedAt' => now(),
        ])->setPaper('a4');

        return $pdf->download('transcript-'.$student->student_number.'.pdf');
    }
}
