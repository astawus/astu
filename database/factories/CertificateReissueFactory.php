<?php

namespace Database\Factories;

use App\Models\Certificate;
use App\Models\CertificateReissue;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CertificateReissue>
 */
class CertificateReissueFactory extends Factory
{
    protected $model = CertificateReissue::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'certificate_id' => Certificate::factory(),
            'replacement_certificate_id' => null,
            'reason' => fake()->sentence(),
            'reissued_by' => null,
            'reissued_at' => now(),
        ];
    }
}
