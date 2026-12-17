<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'school_id' => fn (array $attributes) => Invoice::find($attributes['invoice_id'])?->school_id,
            'student_id' => fn (array $attributes) => Invoice::find($attributes['invoice_id'])?->student_id,
            'amount' => 500,
            'method' => 'manual',
            'reference' => 'REF-'.fake()->unique()->numerify('########'),
            'paid_at' => now(),
            'status' => 'pending',
        ];
    }

    public function verified(): static
    {
        return $this->state(fn () => [
            'status' => 'verified',
            'verified_at' => now(),
        ]);
    }
}
