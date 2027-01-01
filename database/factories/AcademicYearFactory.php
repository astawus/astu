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
        $anchorYear = now()->month >= 9 ? now()->year : now()->year - 1;
        $start = now()->setDate($anchorYear, 9, 1)->startOfDay()->subYears(fake()->numberBetween(0, 2));

        return [
            'school_id' => School::factory(),
            'name' => $start->year.'/'.($start->year + 1),
            'start_date' => $start->copy(),
            'end_date' => $start->copy()->addYear()->month(6)->day(30),
            'is_current' => true,
            'status' => 'active',
        ];
    }
}
