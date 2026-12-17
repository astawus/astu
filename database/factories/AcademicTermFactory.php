<?php

namespace Database\Factories;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicTerm>
 */
class AcademicTermFactory extends Factory
{
    protected $model = AcademicTerm::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'name' => 'Term '.fake()->numberBetween(1, 3),
            'sequence' => fake()->numberBetween(1, 3),
            'start_date' => now()->startOfYear(),
            'end_date' => now()->startOfYear()->addMonths(4),
            'is_current' => true,
        ];
    }

    public function forYear(AcademicYear $year): static
    {
        return $this->state(fn () => [
            'school_id' => $year->school_id,
            'academic_year_id' => $year->id,
        ]);
    }
}
