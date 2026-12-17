<?php

namespace Database\Factories;

use App\Models\School;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    protected $model = Student::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'user_id' => null,
            'student_number' => 'STU-'.fake()->unique()->numerify('######'),
            'first_name' => fake()->firstName(),
            'middle_name' => fake()->optional()->firstName(),
            'last_name' => fake()->lastName(),
            'gender' => fake()->randomElement(['male', 'female']),
            'date_of_birth' => now()->subYears(fake()->numberBetween(12, 19))->subDays(5),
            'nationality' => 'Ethiopian',
            'language' => 'am',
            'admission_date' => now()->startOfYear()->toDateString(),
            'status' => 'active',
        ];
    }

    public function forSchool(School $school): static
    {
        return $this->state(fn () => ['school_id' => $school->id]);
    }

    public function female(): static
    {
        return $this->state(fn () => ['gender' => 'female']);
    }
}
