<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class ReportDefinition extends Model
{
    use BelongsToSchool, HasFactory;

    /**
     * Supported report types and their human labels.
     *
     * @var array<string, string>
     */
    public const TYPES = [
        'students' => 'Students',
        'attendance' => 'Attendance',
        'finance' => 'Finance',
        'results' => 'Results',
        'library' => 'Library circulation',
        'staff_attendance' => 'Staff attendance',
        'staff_leave' => 'Staff leave',
    ];

    /**
     * Supported snapshot schedules and their human labels.
     *
     * @var array<string, string>
     */
    public const SCHEDULES = [
        'none' => 'Manual only',
        'daily' => 'Daily',
        'weekly' => 'Weekly',
        'monthly' => 'Monthly',
    ];

    /**
     * Supported local snapshot formats and their human labels.
     *
     * @var array<string, string>
     */
    public const SNAPSHOT_FORMATS = [
        'csv' => 'CSV',
        'xlsx' => 'Excel (XLSX)',
        'pdf' => 'PDF',
        'html' => 'Standalone HTML',
    ];

    /**
     * Minimum elapsed days before a scheduled snapshot is due again.
     *
     * @var array<string, int>
     */
    public const SCHEDULE_DAYS = [
        'daily' => 1,
        'weekly' => 7,
        'monthly' => 30,
    ];

    /**
     * Human labels for the honest outcome of the last scheduled delivery attempt.
     *
     * @var array<string, string>
     */
    public const DELIVERY_STATUS_LABELS = [
        'sent' => 'Email sent',
        'queued' => 'Email queued',
        'uploaded' => 'Uploaded off-site',
        'accepted' => 'Accepted by email and off-site',
        'partial' => 'Partial delivery failure',
        'failed' => 'Delivery failed',
    ];

    protected $fillable = [
        'school_id', 'name', 'type', 'filters', 'schedule', 'snapshot_format', 'delivery_email',
        'delivery_offsite', 'last_run_at', 'last_status', 'last_row_count',
        'last_error', 'last_delivery_at', 'last_delivery_status', 'last_delivery_error',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'delivery_offsite' => 'boolean',
            'last_run_at' => 'datetime',
            'last_row_count' => 'integer',
            'last_delivery_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst(str_replace('_', ' ', (string) $this->type));
    }

    public function scheduleLabel(): string
    {
        return self::SCHEDULES[$this->schedule] ?? ucfirst(str_replace('_', ' ', (string) $this->schedule));
    }

    public function snapshotFormat(): string
    {
        $format = strtolower(trim((string) $this->snapshot_format));

        return array_key_exists($format, self::SNAPSHOT_FORMATS) ? $format : 'csv';
    }

    public function snapshotFormatLabel(): string
    {
        return self::SNAPSHOT_FORMATS[$this->snapshotFormat()];
    }

    public function isDue(?Carbon $now = null): bool
    {
        if (($this->schedule ?? 'none') === 'none') {
            return false;
        }

        $days = self::SCHEDULE_DAYS[$this->schedule] ?? null;

        if ($days === null) {
            return false;
        }

        if ($this->last_run_at === null) {
            return true;
        }

        $now ??= now();

        return $this->last_run_at->lte($now->copy()->subDays($days));
    }

    public function hasDelivery(): bool
    {
        return trim((string) $this->delivery_email) !== '' || (bool) $this->delivery_offsite;
    }

    public function deliveryLabel(): string
    {
        $parts = [];

        if (trim((string) $this->delivery_email) !== '') {
            $parts[] = 'Email: '.trim((string) $this->delivery_email);
        }

        if ((bool) $this->delivery_offsite) {
            $parts[] = 'Off-site upload';
        }

        return $parts === [] ? 'Local only' : implode('; ', $parts);
    }

    public function deliveryStatusLabel(): string
    {
        if ($this->last_delivery_status === null || $this->last_delivery_status === '') {
            return 'Never delivered';
        }

        return self::DELIVERY_STATUS_LABELS[$this->last_delivery_status]
            ?? ucfirst(str_replace('_', ' ', (string) $this->last_delivery_status));
    }
}
