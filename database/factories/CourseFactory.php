<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    protected $model = Course::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'category_id' => null,
            'subject_id' => null,
            'grade_level_id' => null,
            'instructor_id' => null,
            'code' => 'CRS-'.Str::upper(Str::random(6)),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'price' => 0,
            'currency' => 'ETB',
            'is_free' => true,
            'course_type' => 'supplementary',
            'status' => 'draft',
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'published_at' => now(),
        ]);
    }

    public function paid(float $price = 500): static
    {
        return $this->state(fn () => [
            'is_free' => false,
            'price' => $price,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn () => [
            'status' => 'archived',
            'published_at' => null,
        ]);
    }
}
