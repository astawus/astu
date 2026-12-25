<?php

namespace Database\Factories;

use App\Models\FeeExemption;
use App\Models\School;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeeExemption>
 */
class FeeExemptionFactory extends Factory
{
    protected $model = FeeExemption::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'student_id' => Student::factory(),
            'academic_year_id' => null,
            'fee_category' => 'lms_access',
            'reason' => fake()->sentence(4),
            'valid_from' => null,
            'valid_to' => null,
            'is_active' => true,
            'approved_by' => null,
        ];
    }
}
