<?php

namespace Database\Factories;

use App\Models\School;
use App\Models\SmsCampaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SmsCampaign>
 */
class SmsCampaignFactory extends Factory
{
    protected $model = SmsCampaign::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'name' => fake()->sentence(3),
            'body' => fake()->sentence(12),
            'audience' => 'parents',
            'filters' => [
                'grade_level_id' => null,
                'section_id' => null,
                'guardian_scope' => 'primary',
                'verified_only' => false,
                'student_status' => 'active',
                'staff_status' => 'active',
            ],
            'status' => SmsCampaign::STATUS_DRAFT,
            'scheduled_at' => null,
            'recipient_count' => 0,
            'created_by' => User::factory(),
            'dispatched_at' => null,
            'failure_reason' => null,
        ];
    }

    public function forSchool(School $school): static
    {
        return $this->state(fn () => ['school_id' => $school->id]);
    }

    public function scheduled(\DateTimeInterface|string|null $at = null): static
    {
        return $this->state(fn () => [
            'status' => SmsCampaign::STATUS_SCHEDULED,
            'scheduled_at' => $at ?? now()->addHour(),
        ]);
    }
}
