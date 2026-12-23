<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceAdjustment extends Model
{
    use BelongsToSchool, HasFactory;

    /**
     * Supported adjustment sources and their human labels.
     *
     * @var array<string, string>
     */
    public const SOURCES = [
        'manual' => 'Manual adjustment',
        'refund' => 'Approved refund',
        'scholarship' => 'Scholarship',
    ];

    /**
     * Supported adjustment directions and their human labels.
     *
     * @var array<string, string>
     */
    public const DIRECTIONS = [
        'credit' => 'Credit (reduces amount owed)',
        'debit' => 'Debit (increases amount owed)',
    ];

    protected $fillable = [
        'school_id', 'student_id', 'academic_year_id', 'fee_type_id', 'invoice_id',
        'refund_id', 'scholarship_id', 'reference_number', 'source', 'direction',
        'amount', 'currency', 'reason', 'recorded_by', 'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'recorded_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    public function scholarship(): BelongsTo
    {
        return $this->belongsTo(Scholarship::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? ucfirst(str_replace('_', ' ', (string) $this->source));
    }

    public function directionLabel(): string
    {
        return self::DIRECTIONS[$this->direction] ?? ucfirst(str_replace('_', ' ', (string) $this->direction));
    }
}
