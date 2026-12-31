<?php

namespace Database\Factories;

use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamMarkCorrection;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamMarkCorrection>
 */
class ExamMarkCorrectionFactory extends Factory
{
    protected $model = ExamMarkCorrection::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => fn (array $attributes) => Exam::query()->find($attributes['exam_id'])?->school_id,
            'exam_id' => Exam::factory(),
            'student_id' => Student::factory(),
            'exam_mark_id' => fn (array $attributes) => ExamMark::factory()->create([
                'exam_id' => $attributes['exam_id'],
                'school_id' => Exam::query()->find($attributes['exam_id'])?->school_id,
                'student_id' => $attributes['student_id'],
            ])->id,
            'old_marks_obtained' => 60,
            'old_is_absent' => false,
            'new_marks_obtained' => 65,
            'new_is_absent' => false,
            'reason' => fake()->sentence(),
            'corrected_by' => null,
        ];
    }
}
