<?php

namespace App\Http\Resources;

use App\Models\Exam;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Exam
 */
class ExamResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'academic_year_id' => $this->academic_year_id,
            'academic_term_id' => $this->academic_term_id,
            'grade_level_id' => $this->grade_level_id,
            'section_id' => $this->section_id,
            'subject_id' => $this->subject_id,
            'title' => $this->title,
            'type' => $this->type,
            'exam_date' => $this->exam_date?->toDateString(),
            'max_marks' => (float) $this->max_marks,
            'pass_marks' => (float) $this->pass_marks,
            'weight' => (float) $this->weight,
            'duration_minutes' => $this->duration_minutes,
            'instructions' => $this->instructions,
            'status' => $this->status,
            'published_at' => $this->published_at?->toIso8601String(),
            'locked_at' => $this->locked_at?->toIso8601String(),
            'subject' => $this->whenLoaded('subject', fn () => $this->subject ? [
                'id' => $this->subject->id,
                'name' => $this->subject->name,
                'code' => $this->subject->code,
            ] : null),
            'section' => $this->whenLoaded('section', fn () => $this->section ? [
                'id' => $this->section->id,
                'name' => $this->section->name,
            ] : null),
            'grade_level' => $this->whenLoaded('gradeLevel', fn () => $this->gradeLevel ? [
                'id' => $this->gradeLevel->id,
                'name' => $this->gradeLevel->name,
                'level' => $this->gradeLevel->level,
            ] : null),
            'academic_term' => $this->whenLoaded('academicTerm', fn () => $this->academicTerm ? [
                'id' => $this->academicTerm->id,
                'name' => $this->academicTerm->name,
            ] : null),
            'marks_count' => $this->whenCounted('marks'),
            'marks' => $this->whenLoaded('marks', fn () => $this->marks->map(fn ($mark) => [
                'id' => $mark->id,
                'student_id' => $mark->student_id,
                'marks_obtained' => $mark->marks_obtained === null ? null : (float) $mark->marks_obtained,
                'is_absent' => (bool) $mark->is_absent,
                'remarks' => $mark->remarks,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
