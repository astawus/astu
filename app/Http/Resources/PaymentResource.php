<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'invoice_id' => $this->invoice_id,
            'student_id' => $this->student_id,
            'amount' => (float) $this->amount,
            'method' => $this->method,
            'provider_transaction_id' => $this->provider_transaction_id,
            'reference' => $this->reference,
            'payer_phone' => $this->payer_phone,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'status' => $this->status,
            'receipt_number' => $this->receipt_number,
            'rejection_reason' => $this->rejection_reason,
            'notes' => $this->notes,
            'submitted_by' => $this->submitted_by,
            'verified_by' => $this->verified_by,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice ? [
                'id' => $this->invoice->id,
                'invoice_number' => $this->invoice->invoice_number,
                'category' => $this->invoice->category,
                'amount' => (float) $this->invoice->amount,
                'balance' => (float) $this->invoice->balance,
                'status' => $this->invoice->status,
            ] : null),
            'student' => $this->whenLoaded('student', fn () => $this->student ? [
                'id' => $this->student->id,
                'student_number' => $this->student->student_number,
                'full_name' => $this->student->fullName(),
            ] : null),
            'verifier' => $this->whenLoaded('verifier', fn () => $this->verifier ? [
                'id' => $this->verifier->id,
                'name' => $this->verifier->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
