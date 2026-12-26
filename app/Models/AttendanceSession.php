<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceSession extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id', 'academic_year_id', 'academic_term_id', 'grade_level_id',
        'section_id', 'subject_id', 'teacher_id', 'date', 'session_label',
        'status', 'revision', 'submitted_by', 'submitted_at', 'locked_by', 'locked_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'revision' => 'integer',
            'submitted_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }
}
