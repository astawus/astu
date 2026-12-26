<?php

namespace Database\Factories;

use App\Models\IndicatorDefinition;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IndicatorDefinition>
 */
class IndicatorDefinitionFactory extends Factory
{
    protected $model = IndicatorDefinition::class;

    public function definition(): array
    {
        return array_merge(IndicatorDefinition::defaultCatalog()['attendance_rate'], [
            'school_id' => School::factory(),
            'code' => 'custom_'.fake()->unique()->numerify('####'),
            'is_active' => true,
        ]);
    }

    public function forSchool(School $school): static
    {
        return $this->state(fn () => ['school_id' => $school->id]);
    }

    public function forMetric(string $metricKey): static
    {
        return $this->state(function () use ($metricKey): array {
            $metric = IndicatorDefinition::METRICS[$metricKey] ?? null;

            if ($metric === null) {
                throw new \InvalidArgumentException("Unknown indicator metric key [{$metricKey}].");
            }

            return $metric;
        });
    }
}
