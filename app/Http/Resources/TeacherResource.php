<?php

namespace App\Http\Resources;

use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Teacher
 */
class TeacherResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'user_id' => $this->user_id,
            'employee_no' => $this->employee_no,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'full_name' => $this->fullName(),
            'gender' => $this->gender,
            'phone' => $this->phone,
            'email' => $this->email,
            'qualification' => $this->qualification,
            'specialization' => $this->specialization,
            'employment_date' => $this->employment_date?->toDateString(),
            'status' => $this->status,
            'assignments' => $this->whenLoaded('assignments', fn () => $this->assignments->map(fn ($assignment) => [
                'id' => $assignment->id,
                'subject_id' => $assignment->subject_id,
                'grade_level_id' => $assignment->grade_level_id,
                'section_id' => $assignment->section_id,
                'academic_year_id' => $assignment->academic_year_id,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
