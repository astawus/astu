<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\Section;
use App\Models\Student;
use App\Services\ResultService;
use App\Services\StudentPerformanceMonitoringService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentMonitoringController extends Controller
{
    public function index(Request $request, ResultService $results): View
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $years = AcademicYear::query()
            ->where('school_id', $school->id)
            ->orderByDesc('start_date')
            ->get();
        $year = $request->integer('academic_year_id')
            ? $years->firstWhere('id', $request->integer('academic_year_id'))
            : ($years->firstWhere('is_current', true) ?? $years->first());

        $query = Student::query()
            ->where('school_id', $school->id)
            ->with(['activeEnrollment.gradeLevel', 'activeEnrollment.section'])
            ->when($request->filled('grade_level_id'), fn ($q) => $q->whereHas('enrollments', fn ($inner) => $inner
                ->where('school_id', $school->id)
                ->where('grade_level_id', $request->integer('grade_level_id'))))
            ->when($request->filled('section_id'), fn ($q) => $q->whereHas('enrollments', fn ($inner) => $inner
                ->where('school_id', $school->id)
                ->where('section_id', $request->integer('section_id'))))
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->string('status')));

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search): void {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('student_number', 'like', "%{$search}%");
            });
        }

        $students = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->withQueryString();

        $ids = $students->getCollection()->pluck('id')->all();
        $averages = $results->averagesForStudents($ids, $year?->id);
        $attendanceRates = $year ? $results->attendanceRatesForStudents($ids, $year) : [];

        return view('analytics.students.index', [
            'students' => $students,
            'averages' => $averages,
            'attendanceRates' => $attendanceRates,
            'years' => $years,
            'year' => $year,
            'grades' => GradeLevel::query()->where('school_id', $school->id)->orderBy('level')->get(),
            'sections' => Section::query()->where('school_id', $school->id)->with('gradeLevel')->orderBy('name')->get(),
            'filters' => $request->only(['q', 'grade_level_id', 'section_id', 'status', 'academic_year_id']),
        ]);
    }

    public function show(Request $request, Student $student, StudentPerformanceMonitoringService $service): View
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);
        $this->ensureTenant($student);
        abort_unless((int) $student->school_id === (int) $school->id, 404);

        $years = AcademicYear::query()
            ->where('school_id', $student->school_id)
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $year = null;

        if ($request->filled('academic_year_id')) {
            $year = $years->firstWhere('id', $request->integer('academic_year_id'));
            abort_unless($year, 404);
        } else {
            $year = $years->firstWhere('is_current', true) ?? $years->first();
        }

        return view('analytics.students.show', $service->dashboard($student, $year));
    }
}
