<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class SmsCampaign extends Model
{
    use BelongsToSchool, HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_FAILED = 'failed';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SCHEDULED,
        self::STATUS_QUEUED,
        self::STATUS_PROCESSING,
        self::STATUS_DISPATCHED,
        self::STATUS_FAILED,
    ];

    protected $fillable = [
        'school_id', 'name', 'body', 'audience', 'filters', 'status',
        'scheduled_at', 'recipient_count', 'created_by', 'dispatched_at',
        'failure_reason',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'recipient_count' => 'integer',
            'scheduled_at' => 'datetime',
            'dispatched_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function messages(): MorphMany
    {
        return $this->morphMany(NotificationOutbox::class, 'notifiable');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }
}
