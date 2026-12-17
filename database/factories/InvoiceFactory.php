<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\School;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    public function definition(): array
    {
        $amount = fake()->randomElement([500, 1000, 1500, 2500]);

        return [
            'school_id' => School::factory(),
            'student_id' => Student::factory(),
            'category' => 'school',
            'invoice_number' => 'INV-'.Str::upper(Str::random(8)),
            'description' => 'School fee invoice',
            'amount' => $amount,
            'amount_paid' => 0,
            'balance' => $amount,
            'currency' => 'ETB',
            'due_date' => now()->addMonth()->toDateString(),
            'status' => 'unpaid',
        ];
    }

    public function lms(float $amount = 500): static
    {
        return $this->state(fn () => [
            'category' => 'lms',
            'description' => 'LMS access fee',
            'amount' => $amount,
            'balance' => $amount,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'amount_paid' => $attributes['amount'],
            'balance' => 0,
            'status' => 'paid',
        ]);
    }
}
