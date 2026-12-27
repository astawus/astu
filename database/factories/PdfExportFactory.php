<?php

namespace Database\Factories;

use App\Models\PdfExport;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PdfExport>
 */
class PdfExportFactory extends Factory
{
    protected $model = PdfExport::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'user_id' => User::factory(),
            'student_id' => Student::factory(),
            'type' => PdfExport::TYPE_REPORT_CARD,
            'params' => [],
            'status' => PdfExport::STATUS_QUEUED,
            'filename' => 'report-card-'.fake()->numerify('STU-####').'.pdf',
            'path' => null,
            'error' => null,
            'expires_at' => null,
            'completed_at' => null,
        ];
    }

    public function forSchool(School $school): static
    {
        return $this->state(fn () => ['school_id' => $school->id]);
    }

    public function completed(?string $path = null): static
    {
        return $this->state(fn () => [
            'status' => PdfExport::STATUS_COMPLETED,
            'path' => $path ?? 'pdf-exports/test/export.pdf',
            'expires_at' => now()->addDay(),
            'completed_at' => now(),
        ]);
    }

    public function failed(string $error = 'PDF generation failed.'): static
    {
        return $this->state(fn () => [
            'status' => PdfExport::STATUS_FAILED,
            'error' => $error,
            'expires_at' => now()->addDay(),
        ]);
    }
}
