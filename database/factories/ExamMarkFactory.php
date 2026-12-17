<?php

namespace Database\Factories;

use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamMark>
 */
class ExamMarkFactory extends Factory
{
    protected $model = ExamMark::class;

    public function definition(): array
    {
        return [
            'exam_id' => Exam::factory(),
            'school_id' => fn (array $attributes) => Exam::find($attributes['exam_id'])?->school_id,
            'student_id' => Student::factory(),
            'marks_obtained' => fake()->numberBetween(40, 100),
            'is_absent' => false,
        ];
    }
}
