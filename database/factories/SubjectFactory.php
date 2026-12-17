<?php

namespace Database\Factories;

use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    protected $model = Subject::class;

    public function definition(): array
    {
        $name = fake()->randomElement(['Mathematics', 'English', 'Physics', 'Biology', 'Chemistry', 'Civics', 'Geography', 'History']);

        return [
            'school_id' => School::factory(),
            'grade_level_id' => GradeLevel::factory(),
            'name' => $name,
            'code' => Str::upper(Str::substr($name, 0, 3)).fake()->unique()->numberBetween(100, 999),
            'category' => 'core',
            'credit' => 1,
            'max_marks' => 100,
            'pass_marks' => 50,
            'status' => 'active',
        ];
    }

    public function forGrade(GradeLevel $gradeLevel): static
    {
        return $this->state(fn () => [
            'school_id' => $gradeLevel->school_id,
            'grade_level_id' => $gradeLevel->id,
        ]);
    }
}
