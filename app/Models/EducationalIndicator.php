<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EducationalIndicator extends Model
{
    public const UNITS = ['percent', 'ratio', 'count', 'students', 'currency'];

    public const DATA_QUALITIES = ['verified', 'estimated', 'partial', 'unverified'];

    protected $fillable = [
        'school_id', 'code', 'name', 'definition', 'numerator_label',
        'denominator_label', 'value', 'unit', 'period', 'data_source', 'data_quality',
    ];

    protected function casts(): array
    {
        return ['value' => 'decimal:2'];
    }
}
