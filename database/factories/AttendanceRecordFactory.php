<?php

namespace Database\Factories;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceRecord>
 */
class AttendanceRecordFactory extends Factory
{
    protected $model = AttendanceRecord::class;

    public function definition(): array
    {
        return [
            'attendance_session_id' => AttendanceSession::factory(),
            'school_id' => fn (array $attributes) => AttendanceSession::find($attributes['attendance_session_id'])?->school_id,
            'student_id' => Student::factory(),
            'status' => 'present',
            'remarks' => null,
        ];
    }

    public function absent(): static
    {
        return $this->state(fn () => ['status' => 'absent']);
    }
}
