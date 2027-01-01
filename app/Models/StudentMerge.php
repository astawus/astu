<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentMerge extends Model
{
    protected $fillable = [
        'school_id', 'source_student_id', 'target_student_id',
        'source_snapshot', 'target_snapshot_before', 'moved_fields',
        'record_counts', 'conflicts', 'reason', 'merged_by', 'merged_at',
    ];

    protected function casts(): array
    {
        return [
            'source_snapshot' => 'array',
            'target_snapshot_before' => 'array',
            'moved_fields' => 'array',
            'record_counts' => 'array',
            'conflicts' => 'array',
            'merged_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function sourceStudent(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'source_student_id')->withTrashed();
    }

    public function targetStudent(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'target_student_id')->withTrashed();
    }

    public function mergedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merged_by');
    }
}
