<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SmsLog extends Model
{
    protected $fillable = [
        'notification_outbox_id', 'school_id', 'provider', 'direction', 'phone',
        'body', 'status', 'http_status', 'request_payload', 'response_body', 'error',
    ];

    protected function casts(): array
    {
        return ['request_payload' => 'array'];
    }

    public function outbox(): BelongsTo
    {
        return $this->belongsTo(NotificationOutbox::class, 'notification_outbox_id');
    }
}
