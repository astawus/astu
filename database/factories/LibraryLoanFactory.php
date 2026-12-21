<?php

namespace Database\Factories;

use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\School;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LibraryLoan>
 */
class LibraryLoanFactory extends Factory
{
    protected $model = LibraryLoan::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'library_copy_id' => LibraryCopy::factory(),
            'student_id' => Student::factory(),
            'issued_by' => null,
            'returned_by' => null,
            'borrowed_at' => now(),
            'due_date' => now()->addDays(14)->toDateString(),
            'returned_at' => null,
            'lost_at' => null,
            'lost_by' => null,
            'status' => LibraryLoan::STATUS_BORROWED,
            'fine_amount' => 0,
            'fine_invoice_id' => null,
            'notes' => null,
            'renewal_count' => 0,
            'last_renewed_at' => null,
        ];
    }

    public function forSchool(School $school): static
    {
        return $this->state(fn () => ['school_id' => $school->id]);
    }

    public function returned(): static
    {
        return $this->state(fn () => [
            'status' => LibraryLoan::STATUS_RETURNED,
            'returned_at' => now(),
        ]);
    }
}
