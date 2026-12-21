<?php

namespace Database\Factories;

use App\Models\LibraryTitle;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LibraryTitle>
 */
class LibraryTitleFactory extends Factory
{
    protected $model = LibraryTitle::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'title' => fake()->sentence(3),
            'author' => fake()->name(),
            'publisher' => fake()->company(),
            'isbn' => fake()->isbn13(),
            'category' => fake()->randomElement(['Textbook', 'Reference', 'Fiction', 'Past papers']),
            'description' => fake()->sentence(10),
            'loan_days' => 14,
            'max_renews' => 2,
            'fine_per_day' => 5,
            'replacement_fee' => 0,
            'accrue_fines_daily' => false,
        ];
    }

    public function forSchool(School $school): static
    {
        return $this->state(fn () => ['school_id' => $school->id]);
    }
}
