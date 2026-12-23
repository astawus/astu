<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Scholarship extends Model
{
    use BelongsToSchool;

    protected $fillable = [
        'school_id', 'student_id', 'fee_type_id', 'name', 'discount_percent',
        'discount_amount', 'academic_year_id', 'is_active', 'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'discount_percent' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function adjustment(): HasOne
    {
        return $this->hasOne(FinanceAdjustment::class);
    }

    public function discountLabel(): string
    {
        if ($this->discount_percent !== null) {
            return rtrim(rtrim(number_format((float) $this->discount_percent, 2), '0'), '.').'%';
        }

        if ($this->discount_amount !== null) {
            return number_format((float) $this->discount_amount, 2).' ETB';
        }

        return '-';
    }
}
