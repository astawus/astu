<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimetableSubstitution extends Model
{
    use BelongsToSchool, HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ASSIGNED = 'assigned';

    protected $fillable = [
        'school_id', 'timetable_session_id', 'date', 'absent_teacher_id',
        'substitute_teacher_id', 'status', 'reason', 'created_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TimetableSession::class, 'timetable_session_id');
    }

    public function absentTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'absent_teacher_id');
    }

    public function substituteTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'substitute_teacher_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isAssigned(): bool
    {
        return $this->status === self::STATUS_ASSIGNED && $this->substitute_teacher_id !== null;
    }

    public function statusLabel(): string
    {
        return $this->isAssigned() ? 'Assigned' : 'Pending';
    }
}
