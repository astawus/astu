<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EducationalIndicator extends Model
{
    public const UNITS = ['percent', 'ratio', 'count', 'students', 'currency'];

    public const DATA_QUALITIES = ['verified', 'estimated', 'partial', 'unverified'];

    public const THRESHOLD_DIRECTIONS = [
        'at_least' => 'At least threshold',
        'at_most' => 'At most threshold',
    ];

    protected $fillable = [
        'school_id', 'code', 'name', 'definition', 'numerator_label',
        'denominator_label', 'calculation_method', 'value', 'unit', 'period',
        'data_source', 'responsible_unit', 'performance_threshold', 'threshold_direction',
        'data_quality',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'performance_threshold' => 'decimal:2',
        ];
    }
}
