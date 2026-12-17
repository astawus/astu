<?php

namespace Database\Factories;

use App\Models\Assignment;
use App\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assignment>
 */
class AssignmentFactory extends Factory
{
    protected $model = Assignment::class;

    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'school_id' => fn (array $attributes) => Course::find($attributes['course_id'])?->school_id,
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'due_at' => now()->addWeek(),
            'max_marks' => 20,
            'is_published' => true,
        ];
    }
}
