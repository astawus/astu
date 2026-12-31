<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentReadmission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentReadmission>
 */
class StudentReadmissionFactory extends Factory
{
    protected $model = StudentReadmission::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'student_id' => Student::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'grade_level_id' => GradeLevel::factory(),
            'section_id' => null,
            'previous_status' => 'transferred',
            'readmitted_on' => now()->toDateString(),
            'reason' => fake()->sentence(),
            'created_by' => null,
        ];
    }
}
