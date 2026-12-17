<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ExamResource;
use App\Models\Exam;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ExamController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->schoolId();

        $user = $request->user();
        $canSeeAll = $this->canSeeAllExams($request);
        $teacher = Teacher::query()->where('user_id', $user->id)->first();

        $query = Exam::query()
            ->with(['subject', 'gradeLevel', 'section', 'academicTerm', 'academicYear'])
            ->withCount(['marks', 'questions']);

        if (! $canSeeAll) {
            $sectionIds = $teacher
                ? TeacherAssignment::query()->where('teacher_id', $teacher->id)->pluck('section_id')->unique()
                : collect();

            $query->whereIn('section_id', $sectionIds);
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($type = $request->string('type')->toString()) {
            $query->where('type', $type);
        }

        if ($sectionId = $request->integer('section_id')) {
            $query->where('section_id', $sectionId);
        }

        if ($subjectId = $request->integer('subject_id')) {
            $query->where('subject_id', $subjectId);
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where('title', 'like', "%{$search}%");
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return ExamResource::collection(
            $query->latest()->paginate($perPage)->withQueryString()
        );
    }

    public function show(Request $request, Exam $exam): ExamResource|JsonResponse
    {
        $this->ensureTenant($exam);

        $canSeeAll = $this->canSeeAllExams($request);
        $user = $request->user();

        if (! $canSeeAll) {
            $teacher = Teacher::query()->where('user_id', $user->id)->first();

            $assigned = $teacher && TeacherAssignment::query()
                ->where('teacher_id', $teacher->id)
                ->where('section_id', $exam->section_id)
                ->exists();

            abort_unless($assigned, 403, 'You are not assigned to this examination section.');
        }

        $relations = ['subject', 'gradeLevel', 'section', 'academicTerm', 'academicYear'];

        if ($user->hasPermission('exams.marks') || $canSeeAll) {
            $relations[] = 'marks';
        }

        $exam->load($relations)->loadCount(['marks', 'questions']);

        return new ExamResource($exam);
    }

    protected function canSeeAllExams(Request $request): bool
    {
        $user = $request->user();

        return $user->hasPermission('exams.approve')
            || $user->hasPermission('exams.lock')
            || $user->hasPermission('exams.publish');
    }
}
