<?php

namespace Database\Factories;

use App\Models\ReportDefinition;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportDefinition>
 */
class ReportDefinitionFactory extends Factory
{
    protected $model = ReportDefinition::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'name' => fake()->unique()->words(2, true),
            'type' => 'students',
            'filters' => ['student_status' => 'active'],
            'schedule' => 'none',
            'last_run_at' => null,
            'last_status' => null,
            'last_row_count' => null,
            'last_error' => null,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function forSchool(School $school): static
    {
        return $this->state(fn () => ['school_id' => $school->id]);
    }
}
