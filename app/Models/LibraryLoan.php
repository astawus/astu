<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LibraryLoan extends Model
{
    use BelongsToSchool, HasFactory;

    public const STATUS_BORROWED = 'borrowed';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_LOST = 'lost';

    protected $fillable = [
        'school_id', 'library_copy_id', 'student_id', 'issued_by', 'returned_by',
        'borrowed_at', 'due_date', 'returned_at', 'lost_at', 'lost_by', 'status',
        'fine_amount', 'fine_invoice_id', 'notes', 'renewal_count', 'last_renewed_at',
        'accrued_fine_days',
    ];

    protected function casts(): array
    {
        return [
            'borrowed_at' => 'datetime',
            'due_date' => 'date',
            'returned_at' => 'datetime',
            'lost_at' => 'datetime',
            'last_renewed_at' => 'datetime',
            'renewal_count' => 'integer',
            'fine_amount' => 'decimal:2',
            'accrued_fine_days' => 'integer',
        ];
    }

    public function copy(): BelongsTo
    {
        return $this->belongsTo(LibraryCopy::class, 'library_copy_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function lostReporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lost_by');
    }

    public function fineInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'fine_invoice_id');
    }

    public function isOverdue(?CarbonInterface $asOf = null): bool
    {
        return $this->status === self::STATUS_BORROWED
            && $this->due_date !== null
            && $this->due_date->copy()->startOfDay()->lt(($asOf ?? today())->copy()->startOfDay());
    }

    public function daysOverdue(?CarbonInterface $asOf = null): int
    {
        if ($this->status !== self::STATUS_BORROWED || $this->due_date === null) {
            return 0;
        }

        $today = ($asOf ?? today())->copy()->startOfDay();
        $due = $this->due_date->copy()->startOfDay();

        if (! $today->gt($due)) {
            return 0;
        }

        return (int) $due->diffInDays($today);
    }

    public function estimatedFine(?CarbonInterface $asOf = null): float
    {
        $days = $this->daysOverdue($asOf);

        if ($days <= 0) {
            return 0.0;
        }

        return round($days * (float) ($this->copy?->title?->fine_per_day ?? 0), 2);
    }

    public function canRenew(?CarbonInterface $asOf = null): bool
    {
        if ($this->status !== self::STATUS_BORROWED || $this->isOverdue($asOf)) {
            return false;
        }

        $maxRenews = max(0, (int) ($this->copy?->title?->max_renews ?? 0));

        return $this->renewal_count < $maxRenews;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_BORROWED => 'Borrowed',
            self::STATUS_RETURNED => 'Returned',
            self::STATUS_LOST => 'Lost',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }
}
