<?php

namespace Database\Factories;

use App\Models\School;
use App\Models\Student;
use App\Models\StudentTransfer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentTransfer>
 */
class StudentTransferFactory extends Factory
{
    protected $model = StudentTransfer::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'from_school_id' => School::factory(),
            'to_school_id' => null,
            'destination_school' => fake()->company().' School',
            'from_enrollment_id' => null,
            'transfer_date' => now()->toDateString(),
            'reason' => fake()->sentence(),
            'created_by' => null,
        ];
    }
}
