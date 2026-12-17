<?php

namespace Database\Factories;

use App\Models\Guardian;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Guardian>
 */
class GuardianFactory extends Factory
{
    protected $model = Guardian::class;

    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'phone' => '+2519'.fake()->unique()->numerify('########'),
            'email' => fake()->optional()->safeEmail(),
            'address' => fake()->streetAddress(),
            'language' => 'am',
            'preferred_channel' => 'sms',
            'phone_verified_at' => null,
        ];
    }

    public function verified(): static
    {
        return $this->state(fn () => ['phone_verified_at' => now()]);
    }
}
