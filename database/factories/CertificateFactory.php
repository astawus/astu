<?php

namespace Database\Factories;

use App\Models\Certificate;
use App\Models\School;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Certificate>
 */
class CertificateFactory extends Factory
{
    protected $model = Certificate::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'student_id' => Student::factory(),
            'type' => 'completion',
            'title' => 'Certificate of Completion',
            'verification_number' => 'CERT-'.strtoupper(Str::random(12)),
            'academic_year_id' => null,
            'issued_by' => null,
            'issued_at' => now(),
            'meta' => [],
        ];
    }
}
