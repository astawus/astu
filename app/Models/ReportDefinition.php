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
     * Minimum elapsed days before a scheduled snapshot is due again.
     *
     * @var array<string, int>
     */
    public const SCHEDULE_DAYS = [
        'daily' => 1,
        'weekly' => 7,
        'monthly' => 30,
    ];

    protected $fillable = [
        'school_id', 'name', 'type', 'filters', 'schedule', 'last_run_at',
        'last_status', 'last_row_count', 'last_error', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'last_run_at' => 'datetime',
            'last_row_count' => 'integer',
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
}
