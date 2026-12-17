<?php

namespace Database\Factories;

use App\Models\NotificationTemplate;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationTemplate>
 */
class NotificationTemplateFactory extends Factory
{
    protected $model = NotificationTemplate::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'slug' => 'attendance_absence',
            'channel' => 'sms',
            'name' => 'Absence alert to guardian',
            'body' => 'Dear Parent/Guardian, your child {student_name} was marked ABSENT on {date} from {subject_name}, {grade_name} {section_name}, at {school_name}. Please contact the school for further information.',
            'is_active' => true,
        ];
    }
}
