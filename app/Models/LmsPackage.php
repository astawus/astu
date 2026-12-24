<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Database\Factories\LmsPackageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LmsPackage extends Model
{
    /** @use HasFactory<LmsPackageFactory> */
    use BelongsToSchool, HasFactory;

    public const TYPES = ['scorm', 'h5p'];

    protected $fillable = [
        'school_id', 'course_id', 'lesson_id', 'package_type', 'original_name',
        'file_path', 'extract_path', 'entry_point', 'manifest_version', 'metadata',
        'size_bytes', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'size_bytes' => 'integer',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(LmsPackageAttempt::class);
    }

    public function typeLabel(): string
    {
        return match ($this->package_type) {
            'scorm' => $this->manifest_version ? 'SCORM '.$this->manifest_version : 'SCORM',
            'h5p' => 'H5P',
            default => ucfirst((string) $this->package_type),
        };
    }
}
