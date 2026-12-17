<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimetableSession>
 */
class TimetableSessionFactory extends Factory
{
    protected $model = TimetableSession::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'section_id' => Section::factory(),
            'subject_id' => Subject::factory(),
            'teacher_id' => Teacher::factory(),
            'classroom_id' => null,
            'day_of_week' => 1,
            'start_time' => '08:00:00',
            'end_time' => '08:45:00',
        ];
    }
}
