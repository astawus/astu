<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LmsPackage;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LmsPackage>
 */
class LmsPackageFactory extends Factory
{
    protected $model = LmsPackage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'course_id' => Course::factory(),
            'lesson_id' => Lesson::factory(),
            'package_type' => 'scorm',
            'original_name' => 'package.zip',
            'file_path' => 'lms/packages/originals/example.zip',
            'extract_path' => 'lms/packages/extracted/example',
            'entry_point' => 'index.html',
            'manifest_version' => '1.2',
            'metadata' => ['title' => 'Example package'],
            'size_bytes' => 1024,
            'uploaded_by' => null,
        ];
    }
}
