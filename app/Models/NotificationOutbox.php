<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class NotificationOutbox extends Model
{
    use BelongsToSchool, HasFactory;

    protected $table = 'notification_outbox';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_SANDBOX_ACCEPTED = 'sandbox_accepted';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_PENDING_CONFIGURATION = 'pending_configuration';

    protected $fillable = [
        'school_id', 'event_type', 'idempotency_key', 'channel', 'recipient_name',
        'recipient_phone', 'body', 'template_slug', 'notifiable_type', 'notifiable_id',
        'status', 'provider', 'provider_message_id', 'attempts', 'max_attempts',
        'last_error', 'payload', 'available_at', 'submitted_at', 'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'available_at' => 'datetime',
            'submitted_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function smsLogs(): HasMany
    {
        return $this->hasMany(SmsLog::class);
    }

    public function notifiable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isFinal(): bool
    {
        return in_array($this->status, [
            self::STATUS_DELIVERED, self::STATUS_CANCELLED,
        ], true);
    }
}
