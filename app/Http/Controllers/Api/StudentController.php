<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Services\ResultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StudentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->schoolId();

        $query = Student::query()
            ->with(['activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($inner) use ($search) {
                $inner->where('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('student_number', 'like', "%{$search}%")
                    ->orWhere('registration_number', 'like', "%{$search}%");
            });
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($gradeId = $request->integer('grade_level_id')) {
            $query->whereHas('enrollments', fn ($inner) => $inner
                ->where('status', 'active')
                ->where('grade_level_id', $gradeId));
        }

        if ($sectionId = $request->integer('section_id')) {
            $query->whereHas('enrollments', fn ($inner) => $inner
                ->where('status', 'active')
                ->where('section_id', $sectionId));
        }

        $perPage = min(max($request->integer('per_page', 25), 1), 100);

        return StudentResource::collection(
            $query->orderBy('last_name')->orderBy('first_name')->paginate($perPage)->withQueryString()
        );
    }

    public function show(Student $student): StudentResource
    {
        $student->load([
            'activeEnrollment.gradeLevel',
            'activeEnrollment.section',
            'guardians',
        ]);

        return new StudentResource($student);
    }

    public function results(Request $request, Student $student, ResultService $results): JsonResponse
    {
        $yearId = $request->integer('academic_year_id') ?: null;
        $termId = $request->integer('academic_term_id') ?: null;

        $year = null;

        if ($yearId) {
            $year = AcademicYear::query()->findOrFail($yearId);
        }

        $student->load(['activeEnrollment.gradeLevel', 'activeEnrollment.section']);
        $summary = $results->summary($student, $yearId, $termId);

        return response()->json([
            'data' => [
                'student' => new StudentResource($student),
                'academic_year_id' => $year?->id,
                'academic_term_id' => $termId,
                'summary' => $summary,
                'attendance_rate' => $results->attendanceRate($student, $year),
            ],
        ]);
    }
}
