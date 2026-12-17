<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailLog extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_UNCONFIGURED = 'unconfigured';

    protected $fillable = [
        'school_id',
        'to_email',
        'subject',
        'status',
        'error',
    ];
}
