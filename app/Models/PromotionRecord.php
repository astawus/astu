<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionRecord extends Model
{
    use BelongsToSchool;

    protected $fillable = [
        'school_id', 'student_id', 'academic_year_id', 'from_grade_level_id',
        'to_grade_level_id', 'decision', 'average', 'attendance_rate',
        'criteria_snapshot', 'decided_by', 'decided_at', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'average' => 'decimal:2',
            'attendance_rate' => 'decimal:2',
            'criteria_snapshot' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function fromGrade(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class, 'from_grade_level_id');
    }

    public function toGrade(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class, 'to_grade_level_id');
    }
}
