<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LibraryCopy extends Model
{
    use BelongsToSchool, HasFactory;

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_ON_LOAN = 'on_loan';

    public const STATUS_LOST = 'lost';

    public const STATUS_DAMAGED = 'damaged';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUSES = [
        self::STATUS_AVAILABLE => 'Available',
        self::STATUS_ON_LOAN => 'On loan',
        self::STATUS_LOST => 'Lost',
        self::STATUS_DAMAGED => 'Damaged',
        self::STATUS_WITHDRAWN => 'Withdrawn',
    ];

    /**
     * Statuses staff may set directly on a copy (on_loan is managed by circulation).
     *
     * @var list<string>
     */
    public const MANUAL_STATUSES = [
        self::STATUS_AVAILABLE,
        self::STATUS_LOST,
        self::STATUS_DAMAGED,
        self::STATUS_WITHDRAWN,
    ];

    protected $fillable = [
        'school_id', 'library_title_id', 'barcode', 'status', 'shelf_location',
    ];

    public function title(): BelongsTo
    {
        return $this->belongsTo(LibraryTitle::class, 'library_title_id');
    }

    public function loans(): HasMany
    {
        return $this->hasMany(LibraryLoan::class);
    }

    public function activeLoan(): HasOne
    {
        return $this->hasOne(LibraryLoan::class)->where('status', LibraryLoan::STATUS_BORROWED);
    }

    public function isAvailable(): bool
    {
        return $this->status === self::STATUS_AVAILABLE;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }
}
