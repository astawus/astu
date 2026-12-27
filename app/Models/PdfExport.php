<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Database\Factories\PdfExportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PdfExport extends Model
{
    /** @use HasFactory<PdfExportFactory> */
    use BelongsToSchool, HasFactory;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_PROCESSING,
        self::STATUS_COMPLETED,
        self::STATUS_FAILED,
    ];

    public const TYPE_REPORT_CARD = 'report_card';

    public const TYPE_TRANSCRIPT = 'transcript';

    public const TYPES = [
        self::TYPE_REPORT_CARD,
        self::TYPE_TRANSCRIPT,
    ];

    protected $fillable = [
        'school_id', 'user_id', 'student_id', 'type', 'params', 'status',
        'filename', 'path', 'error', 'expires_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_REPORT_CARD => 'Report card',
            self::TYPE_TRANSCRIPT => 'Transcript',
            default => ucfirst(str_replace('_', ' ', (string) $this->type)),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'green',
            self::STATUS_FAILED => 'red',
            self::STATUS_PROCESSING => 'blue',
            default => 'amber',
        };
    }

    public function isDownloadable(): bool
    {
        return $this->status === self::STATUS_COMPLETED
            && $this->path !== null
            && ($this->expires_at === null || $this->expires_at->isFuture())
            && Storage::disk('local')->exists($this->path);
    }
}
