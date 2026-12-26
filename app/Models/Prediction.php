<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Prediction extends Model
{
    public const ENTITY_TYPES = [
        'student', 'subject', 'course', 'section', 'grade', 'school', 'multi_school',
    ];

    protected $fillable = [
        'predictive_model_id', 'school_id', 'student_id', 'subject_id', 'entity_type',
        'entity_id', 'entity_label', 'grade_level_id', 'section_id', 'course_id',
        'academic_year_id', 'academic_term_id', 'target_period', 'predicted_value',
        'actual_value', 'confidence_lower', 'confidence_upper', 'residual',
        'classification_label', 'classification_probability', 'is_estimated', 'split',
        'features', 'prediction_date',
    ];

    protected function casts(): array
    {
        return [
            'predicted_value' => 'decimal:2',
            'actual_value' => 'decimal:2',
            'confidence_lower' => 'decimal:2',
            'confidence_upper' => 'decimal:2',
            'residual' => 'decimal:2',
            'classification_probability' => 'decimal:4',
            'is_estimated' => 'boolean',
            'features' => 'array',
            'prediction_date' => 'datetime',
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(PredictiveModel::class, 'predictive_model_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }
}
