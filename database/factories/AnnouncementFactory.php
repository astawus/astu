<?php

namespace Database\Factories;

use App\Models\Announcement;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Announcement>
 */
class AnnouncementFactory extends Factory
{
    protected $model = Announcement::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'title' => fake()->sentence(5),
            'body' => fake()->paragraphs(2, true),
            'audience' => 'public',
            'publish_at' => now(),
            'is_published' => true,
        ];
    }
}
