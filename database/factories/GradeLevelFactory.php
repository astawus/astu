<?php

namespace Database\Factories;

use App\Models\GradeLevel;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GradeLevel>
 */
class GradeLevelFactory extends Factory
{
    protected $model = GradeLevel::class;

    public function definition(): array
    {
        $level = fake()->numberBetween(7, 12);

        return [
            'school_id' => School::factory(),
            'name' => "Grade {$level}",
            'level' => $level,
            'status' => 'active',
        ];
    }

    public function grade(int $level): static
    {
        return $this->state(fn () => ['name' => "Grade {$level}", 'level' => $level]);
    }
}
