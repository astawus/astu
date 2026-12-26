<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceSyncSubmission extends Model
{
    use BelongsToSchool;

    public const STATUS_APPLIED = 'applied';

    public const STATUS_CONFLICT = 'conflict';

    protected $fillable = [
        'school_id', 'user_id', 'idempotency_key', 'payload_hash',
        'attendance_session_id', 'http_status', 'result_status',
        'conflict_code', 'response_payload',
    ];

    protected function casts(): array
    {
        return [
            'response_payload' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }
}
