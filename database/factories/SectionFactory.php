<?php

namespace Database\Factories;

use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Section>
 */
class SectionFactory extends Factory
{
    protected $model = Section::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'grade_level_id' => GradeLevel::factory(),
            'name' => fake()->randomElement(['A', 'B', 'C', 'D']),
            'capacity' => 40,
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
