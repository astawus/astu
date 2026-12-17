<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicYear>
 */
class AcademicYearFactory extends Factory
{
    protected $model = AcademicYear::class;

    public function definition(): array
    {
        $start = now()->startOfYear()->subYears(fake()->numberBetween(0, 2));

        return [
            'school_id' => School::factory(),
            'name' => $start->year.'/'.($start->year + 1),
            'start_date' => $start->copy()->month(9)->day(1),
            'end_date' => $start->copy()->addYear()->month(6)->day(30),
            'is_current' => true,
            'status' => 'active',
        ];
    }
}
