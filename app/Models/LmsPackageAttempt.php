<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Database\Factories\LmsPackageAttemptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LmsPackageAttempt extends Model
{
    /** @use HasFactory<LmsPackageAttemptFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id', 'lms_package_id', 'student_id', 'completion_status',
        'success_status', 'score_raw', 'score_min', 'score_max', 'lesson_location',
        'suspend_data', 'session_time', 'attempt_count', 'started_at',
        'last_committed_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'score_raw' => 'decimal:2',
            'score_min' => 'decimal:2',
            'score_max' => 'decimal:2',
            'attempt_count' => 'integer',
            'started_at' => 'datetime',
            'last_committed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(LmsPackage::class, 'lms_package_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function isCompleted(): bool
    {
        return $this->completion_status === 'completed' && $this->completed_at !== null;
    }
}
