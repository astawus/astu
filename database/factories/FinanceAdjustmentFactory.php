<?php

namespace Database\Factories;

use App\Models\FinanceAdjustment;
use App\Models\School;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FinanceAdjustment>
 */
class FinanceAdjustmentFactory extends Factory
{
    protected $model = FinanceAdjustment::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'school_id' => fn (array $attributes) => Student::withoutGlobalScopes()->find($attributes['student_id'])?->school_id,
            'academic_year_id' => null,
            'fee_type_id' => null,
            'invoice_id' => null,
            'refund_id' => null,
            'scholarship_id' => null,
            'reference_number' => 'ADJ-'.Str::upper(Str::random(8)),
            'source' => 'manual',
            'direction' => 'credit',
            'amount' => 100,
            'currency' => 'ETB',
            'reason' => 'Manual finance adjustment',
            'recorded_by' => null,
            'recorded_at' => now(),
        ];
    }

    public function forSchool(School $school): static
    {
        return $this->state(fn () => ['school_id' => $school->id]);
    }
}
