<?php

namespace Database\Factories;

use App\Models\LmsPackage;
use App\Models\LmsPackageAttempt;
use App\Models\School;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LmsPackageAttempt>
 */
class LmsPackageAttemptFactory extends Factory
{
    protected $model = LmsPackageAttempt::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'lms_package_id' => LmsPackage::factory(),
            'student_id' => Student::factory(),
            'completion_status' => 'not_attempted',
            'success_status' => null,
            'attempt_count' => 0,
        ];
    }
}
