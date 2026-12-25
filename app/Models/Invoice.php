<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id', 'student_id', 'academic_year_id', 'fee_structure_id', 'course_id',
        'category', 'fee_category', 'billing_period', 'invoice_number', 'description',
        'amount', 'discount_amount', 'scholarship_amount', 'amount_paid',
        'balance', 'currency', 'due_date', 'period_start', 'period_end',
        'status', 'issued_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'scholarship_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'balance' => 'decimal:2',
            'due_date' => 'date',
            'period_start' => 'date',
            'period_end' => 'date',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function feeStructure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Recompute paid amount, balance and status from verified payments only.
     */
    public function recalculate(): void
    {
        $verified = (float) $this->payments()->where('status', 'verified')->sum('amount');
        $this->amount_paid = $verified;
        $this->balance = max(0, round((float) $this->amount - $verified, 2));
        $this->status = match (true) {
            $this->balance <= 0 => 'paid',
            $verified > 0 => 'partial',
            default => 'unpaid',
        };
        $this->save();
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }
}
