<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\Subject;
use Illuminate\Http\JsonResponse;

class AcademicController extends Controller
{
    public function years(): JsonResponse
    {
        $years = AcademicYear::query()
            ->with(['terms' => fn ($query) => $query->orderBy('sequence')])
            ->orderByDesc('start_date')
            ->get()
            ->map(fn (AcademicYear $year) => [
                'id' => $year->id,
                'name' => $year->name,
                'start_date' => $year->start_date?->toDateString(),
                'end_date' => $year->end_date?->toDateString(),
                'is_current' => (bool) $year->is_current,
                'status' => $year->status,
                'terms' => $year->terms->map(fn ($term) => [
                    'id' => $term->id,
                    'name' => $term->name,
                    'sequence' => $term->sequence,
                    'start_date' => $term->start_date?->toDateString(),
                    'end_date' => $term->end_date?->toDateString(),
                    'is_current' => (bool) $term->is_current,
                ])->values(),
            ]);

        return response()->json(['data' => $years]);
    }

    public function gradeLevels(): JsonResponse
    {
        $grades = GradeLevel::query()
            ->with(['sections' => fn ($query) => $query->orderBy('name')])
            ->orderBy('level')
            ->get()
            ->map(fn (GradeLevel $grade) => [
                'id' => $grade->id,
                'name' => $grade->name,
                'level' => $grade->level,
                'status' => $grade->status,
                'sections' => $grade->sections->map(fn ($section) => [
                    'id' => $section->id,
                    'name' => $section->name,
                    'capacity' => $section->capacity,
                ])->values(),
            ]);

        return response()->json(['data' => $grades]);
    }

    public function subjects(): JsonResponse
    {
        $subjects = Subject::query()
            ->with('gradeLevel')
            ->orderBy('name')
            ->get()
            ->map(fn (Subject $subject) => [
                'id' => $subject->id,
                'name' => $subject->name,
                'code' => $subject->code,
                'category' => $subject->category,
                'credit' => $subject->credit,
                'grade_level_id' => $subject->grade_level_id,
                'grade_level' => $subject->gradeLevel ? [
                    'id' => $subject->gradeLevel->id,
                    'name' => $subject->gradeLevel->name,
                    'level' => $subject->gradeLevel->level,
                ] : null,
                'status' => $subject->status,
            ]);

        return response()->json(['data' => $subjects]);
    }
}
