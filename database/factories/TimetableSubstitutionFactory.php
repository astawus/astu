<?php

namespace Database\Factories;

use App\Models\School;
use App\Models\Teacher;
use App\Models\TimetableSession;
use App\Models\TimetableSubstitution;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimetableSubstitution>
 */
class TimetableSubstitutionFactory extends Factory
{
    protected $model = TimetableSubstitution::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'timetable_session_id' => TimetableSession::factory(),
            'date' => now()->toDateString(),
            'absent_teacher_id' => Teacher::factory(),
            'substitute_teacher_id' => null,
            'status' => TimetableSubstitution::STATUS_PENDING,
            'reason' => null,
            'created_by' => null,
        ];
    }

    public function forSchool(School $school): static
    {
        return $this->state(fn () => ['school_id' => $school->id]);
    }

    public function assigned(Teacher $teacher): static
    {
        return $this->state(fn () => [
            'substitute_teacher_id' => $teacher->id,
            'status' => TimetableSubstitution::STATUS_ASSIGNED,
        ]);
    }
}
