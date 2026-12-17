<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Prediction extends Model
{
    protected $fillable = [
        'predictive_model_id', 'school_id', 'student_id', 'subject_id',
        'predicted_value', 'actual_value', 'split', 'features',
    ];

    protected function casts(): array
    {
        return [
            'predicted_value' => 'decimal:2',
            'actual_value' => 'decimal:2',
            'features' => 'array',
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(PredictiveModel::class, 'predictive_model_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
