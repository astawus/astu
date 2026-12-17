<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use BelongsToSchool, HasFactory;

    public const METHODS = [
        'manual', 'cash', 'bank_transfer', 'cbe', 'cbe_birr', 'telebirr',
        'ebirr_kafi', 'ebirr_coopay', 'other',
    ];

    protected $fillable = [
        'school_id', 'invoice_id', 'student_id', 'amount', 'method',
        'provider_transaction_id', 'reference', 'payer_phone', 'paid_at',
        'status', 'verified_by', 'verified_at', 'rejection_reason', 'notes',
        'receipt_number', 'submitted_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }

    /**
     * Amount still available to be requested for refund (pending and approved
     * refund requests both reserve against the verified payment).
     */
    public function refundableAmount(): float
    {
        $reserved = $this->relationLoaded('refunds')
            ? (float) $this->refunds->whereIn('status', ['pending', 'approved'])->sum('amount')
            : (float) $this->refunds()->whereIn('status', ['pending', 'approved'])->sum('amount');

        return max(0.0, round((float) $this->amount - $reserved, 2));
    }
}
