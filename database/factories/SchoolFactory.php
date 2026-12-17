<?php

namespace Database\Factories;

use App\Models\School;
use App\Services\StudentNumberGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<School>
 */
class SchoolFactory extends Factory
{
    protected $model = School::class;

    public function definition(): array
    {
        $name = fake()->unique()->company().' School';

        return [
            'name' => $name,
            'code' => Str::upper(Str::random(6)),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'type' => 'secondary',
            'description' => fake()->sentence(12),
            'region' => 'Addis Ababa',
            'city' => 'Addis Ababa',
            'address' => fake()->streetAddress(),
            'telephone' => '+2519'.fake()->numerify('########'),
            'official_email' => fake()->unique()->safeEmail(),
            'principal_name' => fake()->name(),
            'status' => 'active',
            'settings' => [
                'currency' => 'ETB',
                'lms_access_fee' => 500,
                'lms_fee_required_for_paid_courses' => true,
                'promotion_min_average' => 50,
                'promotion_min_attendance' => 75,
                'attendance_absence_alert' => true,
                'sms_campaigns_enabled' => true,
                'sms_campaign_max_recipients' => 2000,
                'sms_campaign_daily_limit' => 5000,
                'student_number_format' => StudentNumberGenerator::DEFAULT_FORMAT,
                'student_number_seq' => 0,
            ],
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => 'inactive']);
    }
}
