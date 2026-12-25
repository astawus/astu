<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    use BelongsToSchool, HasFactory;

    public const TYPES = ['compulsory', 'supplementary', 'public'];

    public const STATUSES = ['draft', 'pending', 'published', 'archived'];

    protected $fillable = [
        'school_id', 'category_id', 'subject_id', 'grade_level_id', 'instructor_id',
        'code', 'title', 'description', 'objectives', 'prerequisites', 'thumbnail_path',
        'price', 'currency', 'is_free', 'optional_pricing_enabled', 'course_type', 'duration_hours', 'status',
        'published_at', 'created_by', 'submitted_by', 'submitted_at', 'approved_by',
        'approved_at', 'publication_note',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_free' => 'boolean',
            'optional_pricing_enabled' => 'boolean',
            'published_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(LmsCategory::class, 'category_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'instructor_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function modules(): HasMany
    {
        return $this->hasMany(CourseModule::class)->orderBy('position');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('position');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class)->orderByDesc('due_at');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(LmsPackage::class);
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class);
    }

    public function usesOptionalCoursePricing(): bool
    {
        return ! $this->is_free && (float) $this->price > 0
            && ($this->optional_pricing_enabled || $this->course_type === 'public');
    }

    public function requiresPayment(): bool
    {
        return ! $this->is_free && (float) $this->price > 0;
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }
}
