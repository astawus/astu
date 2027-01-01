<?php

namespace App\Http\Resources;

use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Student
 */
class StudentResource extends JsonResource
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
            'student_number' => $this->student_number,
            'registration_number' => $this->registration_number,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'full_name' => $this->fullName(),
            'gender' => $this->gender,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'nationality' => $this->nationality,
            'region' => $this->region,
            'city' => $this->city,
            'address' => $this->address,
            'admission_date' => $this->admission_date?->toDateString(),
            'status' => $this->status,
            'active_enrollment' => $this->whenLoaded('activeEnrollment', fn () => $this->activeEnrollment ? [
                'id' => $this->activeEnrollment->id,
                'academic_year_id' => $this->activeEnrollment->academic_year_id,
                'grade_level_id' => $this->activeEnrollment->grade_level_id,
                'section_id' => $this->activeEnrollment->section_id,
                'roll_number' => $this->activeEnrollment->roll_number,
                'status' => $this->activeEnrollment->status,
                'enrolled_on' => $this->activeEnrollment->enrolled_on?->toDateString(),
                'grade_level' => $this->activeEnrollment->relationLoaded('gradeLevel') && $this->activeEnrollment->gradeLevel ? [
                    'id' => $this->activeEnrollment->gradeLevel->id,
                    'name' => $this->activeEnrollment->gradeLevel->name,
                    'level' => $this->activeEnrollment->gradeLevel->level,
                ] : null,
                'section' => $this->activeEnrollment->relationLoaded('section') && $this->activeEnrollment->section ? [
                    'id' => $this->activeEnrollment->section->id,
                    'name' => $this->activeEnrollment->section->name,
                ] : null,
            ] : null),
            'guardians' => $this->whenLoaded('guardians', fn () => $this->guardians->map(fn ($guardian) => [
                'id' => $guardian->id,
                'full_name' => $guardian->full_name,
                'phone' => $guardian->phone,
                'email' => $guardian->email,
                'relationship' => $guardian->pivot?->relationship,
                'is_primary' => (bool) ($guardian->pivot?->is_primary ?? false),
                'is_emergency' => (bool) ($guardian->pivot?->is_emergency ?? false),
                'phone_verified' => $guardian->phone_verified_at !== null,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
