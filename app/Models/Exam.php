<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    use BelongsToSchool, HasFactory;

    public const TYPES = [
        'continuous_assessment', 'class_test', 'quiz', 'assignment',
        'midterm', 'final', 'practical', 'oral', 'other',
    ];

    protected $fillable = [
        'school_id', 'academic_year_id', 'academic_term_id', 'grade_level_id',
        'section_id', 'subject_id', 'title', 'type', 'exam_date', 'max_marks',
        'pass_marks', 'weight', 'duration_minutes', 'instructions', 'status',
        'created_by', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at',
        'published_at', 'locked_at', 'paper_path', 'paper_original_name',
        'paper_mime_type', 'paper_size_bytes', 'paper_uploaded_by', 'paper_uploaded_at',
    ];

    protected function casts(): array
    {
        return [
            'exam_date' => 'date',
            'max_marks' => 'decimal:2',
            'pass_marks' => 'decimal:2',
            'weight' => 'decimal:2',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
            'locked_at' => 'datetime',
            'paper_size_bytes' => 'integer',
            'paper_uploaded_at' => 'datetime',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function marks(): HasMany
    {
        return $this->hasMany(ExamMark::class);
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(ExamMarkCorrection::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ExamQuestion::class)->orderBy('question_no');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function statusLabel(): string
    {
        return ucfirst(str_replace('_', ' ', $this->status));
    }
}
