<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PredictiveModel extends Model
{
    public const LEVELS = [
        'student' => 'Individual students',
        'subject' => 'Subjects',
        'course' => 'Courses',
        'section' => 'Sections',
        'grade' => 'Grades',
        'school' => 'School',
        'multi_school' => 'Multiple schools',
    ];

    public const VALIDATION_METHODS = [
        'temporal_holdout' => 'Temporal holdout',
        'student_holdout' => 'Deterministic student holdout after prior-period features',
    ];

    protected $fillable = [
        'school_id', 'level', 'name', 'version', 'model_type', 'target', 'target_label',
        'features', 'sample_size', 'train_size', 'test_size', 'r_squared', 'mae', 'rmse',
        'coefficients', 'intercept', 'metrics', 'correlations', 'descriptive_statistics',
        'simple_regressions', 'trend', 'metadata', 'outcome_threshold',
        'training_period_start', 'training_period_end', 'testing_period_start',
        'testing_period_end', 'validation_method', 'limitations', 'prediction_date',
        'notes', 'trained_by', 'trained_at',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'coefficients' => 'array',
            'metrics' => 'array',
            'correlations' => 'array',
            'descriptive_statistics' => 'array',
            'simple_regressions' => 'array',
            'trend' => 'array',
            'metadata' => 'array',
            'r_squared' => 'decimal:4',
            'mae' => 'decimal:4',
            'rmse' => 'decimal:4',
            'intercept' => 'decimal:4',
            'outcome_threshold' => 'decimal:2',
            'training_period_start' => 'date',
            'training_period_end' => 'date',
            'testing_period_start' => 'date',
            'testing_period_end' => 'date',
            'prediction_date' => 'datetime',
            'trained_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function trainedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trained_by');
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(Prediction::class);
    }
}
