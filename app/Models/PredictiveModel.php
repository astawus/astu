<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PredictiveModel extends Model
{
    protected $fillable = [
        'school_id', 'name', 'version', 'target', 'features', 'sample_size',
        'train_size', 'test_size', 'r_squared', 'mae', 'rmse', 'coefficients',
        'intercept', 'notes', 'trained_by', 'trained_at',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'coefficients' => 'array',
            'r_squared' => 'decimal:4',
            'mae' => 'decimal:4',
            'rmse' => 'decimal:4',
            'intercept' => 'decimal:4',
            'trained_at' => 'datetime',
        ];
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(Prediction::class);
    }
}
