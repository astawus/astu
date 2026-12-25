<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeExemption extends Model
{
    use BelongsToSchool, HasFactory;

    public const CATEGORIES = ['lms_access', 'optional_course', 'school_fees', 'all'];

    protected $fillable = [
        'school_id', 'student_id', 'academic_year_id', 'fee_category', 'reason',
        'valid_from', 'valid_to', 'is_active', 'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'valid_from' => 'date',
            'valid_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function covers(string $category): bool
    {
        return $this->fee_category === 'all' || $this->fee_category === $category;
    }
}
