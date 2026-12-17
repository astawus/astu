<?php

namespace Database\Factories;

use App\Models\Exam;
use App\Models\ExamInvigilation;
use App\Models\School;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamInvigilation>
 */
class ExamInvigilationFactory extends Factory
{
    protected $model = ExamInvigilation::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'exam_id' => Exam::factory(),
            'teacher_id' => Teacher::factory(),
            'role' => 'invigilator',
            'classroom_id' => null,
            'notes' => null,
            'created_by' => null,
        ];
    }

    public function forSchool(School $school): static
    {
        return $this->state(fn () => ['school_id' => $school->id]);
    }
}
