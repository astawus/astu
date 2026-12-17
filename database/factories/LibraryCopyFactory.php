<?php

namespace Database\Factories;

use App\Models\LibraryCopy;
use App\Models\LibraryTitle;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LibraryCopy>
 */
class LibraryCopyFactory extends Factory
{
    protected $model = LibraryCopy::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'library_title_id' => LibraryTitle::factory(),
            'barcode' => 'LIB-'.strtoupper(Str::random(8)),
            'status' => LibraryCopy::STATUS_AVAILABLE,
            'shelf_location' => null,
        ];
    }

    public function forSchool(School $school): static
    {
        return $this->state(fn () => ['school_id' => $school->id]);
    }

    public function forTitle(LibraryTitle $title): static
    {
        return $this->state(fn () => [
            'school_id' => $title->school_id,
            'library_title_id' => $title->id,
        ]);
    }
}
