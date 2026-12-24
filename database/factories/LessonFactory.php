<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Lesson;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lesson>
 */
class LessonFactory extends Factory
{
    protected $model = Lesson::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => fn (array $attributes) => Course::query()->find($attributes['course_id'])?->school_id,
            'course_id' => Course::factory(),
            'course_module_id' => null,
            'title' => fake()->sentence(3),
            'content' => fake()->paragraph(),
            'lesson_type' => 'text',
            'video_url' => null,
            'file_path' => null,
            'position' => 1,
            'duration_minutes' => null,
            'is_published' => true,
        ];
    }
}
