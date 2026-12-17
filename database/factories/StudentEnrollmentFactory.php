<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentEnrollment>
 */
class StudentEnrollmentFactory extends Factory
{
    protected $model = StudentEnrollment::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'school_id' => School::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'grade_level_id' => GradeLevel::factory(),
            'section_id' => Section::factory(),
            'roll_number' => fake()->numberBetween(1, 60),
            'status' => 'active',
            'enrolled_on' => now()->startOfYear()->toDateString(),
            'admission_category' => 'regular',
        ];
    }

    public function forStudent(Student $student): static
    {
        return $this->state(fn () => [
            'student_id' => $student->id,
            'school_id' => $student->school_id,
        ]);
    }
}
