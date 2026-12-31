<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Database\Factories\ExamMarkCorrectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamMarkCorrection extends Model
{
    /** @use HasFactory<ExamMarkCorrectionFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id', 'exam_id', 'student_id', 'exam_mark_id',
        'old_marks_obtained', 'old_is_absent', 'new_marks_obtained', 'new_is_absent',
        'reason', 'corrected_by',
    ];

    protected function casts(): array
    {
        return [
            'old_marks_obtained' => 'decimal:2',
            'old_is_absent' => 'boolean',
            'new_marks_obtained' => 'decimal:2',
            'new_is_absent' => 'boolean',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function mark(): BelongsTo
    {
        return $this->belongsTo(ExamMark::class, 'exam_mark_id');
    }

    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
