<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Section;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exam>
 */
class ExamFactory extends Factory
{
    protected $model = Exam::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'grade_level_id' => GradeLevel::factory(),
            'section_id' => Section::factory(),
            'subject_id' => Subject::factory(),
            'title' => fake()->randomElement(['Mid-term', 'Final', 'Class test']).' '.fake()->numberBetween(1, 3),
            'type' => 'class_test',
            'exam_date' => now()->toDateString(),
            'max_marks' => 100,
            'pass_marks' => 50,
            'weight' => 100,
            'status' => 'draft',
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'published_at' => now(),
            'approved_at' => now(),
        ]);
    }
}
