<?php

namespace Database\Factories;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssignmentSubmission>
 */
class AssignmentSubmissionFactory extends Factory
{
    protected $model = AssignmentSubmission::class;

    public function definition(): array
    {
        return [
            'assignment_id' => Assignment::factory(),
            'school_id' => fn (array $attributes) => Assignment::find($attributes['assignment_id'])?->school_id,
            'student_id' => Student::factory(),
            'content' => fake()->paragraph(),
            'submitted_at' => now(),
            'status' => 'submitted',
        ];
    }

    public function graded(float $marks = 15): static
    {
        return $this->state(fn () => [
            'status' => 'graded',
            'marks_obtained' => $marks,
            'graded_at' => now(),
        ]);
    }
}
