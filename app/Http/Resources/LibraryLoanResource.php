<?php

namespace App\Http\Resources;

use App\Models\LibraryLoan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LibraryLoan
 */
class LibraryLoanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'library_copy_id' => $this->library_copy_id,
            'student_id' => $this->student_id,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'borrowed_at' => $this->borrowed_at?->toIso8601String(),
            'due_date' => $this->due_date?->toDateString(),
            'returned_at' => $this->returned_at?->toIso8601String(),
            'lost_at' => $this->lost_at?->toIso8601String(),
            'renewal_count' => (int) $this->renewal_count,
            'max_renews' => $this->whenLoaded('copy', fn () => $this->copy?->relationLoaded('title')
                ? ($this->copy->title ? (int) $this->copy->title->max_renews : null)
                : null),
            'last_renewed_at' => $this->last_renewed_at?->toIso8601String(),
            'fine_amount' => (float) $this->fine_amount,
            'fine_invoice_id' => $this->fine_invoice_id,
            'accrued_fine_days' => (int) $this->accrued_fine_days,
            'notes' => $this->notes,
            'is_overdue' => $this->isOverdue(),
            'days_overdue' => $this->daysOverdue(),
            'estimated_fine' => $this->estimatedFine(),
            'can_renew' => $this->canRenew(),
            'copy' => $this->whenLoaded('copy', fn () => $this->copy
                ? new LibraryCopyResource($this->copy)
                : null),
            'student' => $this->whenLoaded('student', fn () => $this->student ? [
                'id' => $this->student->id,
                'student_number' => $this->student->student_number,
                'full_name' => $this->student->fullName(),
            ] : null),
            'issuer' => $this->whenLoaded('issuer', fn () => $this->issuer ? [
                'id' => $this->issuer->id,
                'name' => $this->issuer->name,
            ] : null),
            'returner' => $this->whenLoaded('returner', fn () => $this->returner ? [
                'id' => $this->returner->id,
                'name' => $this->returner->name,
            ] : null),
            'lost_reporter' => $this->whenLoaded('lostReporter', fn () => $this->lostReporter ? [
                'id' => $this->lostReporter->id,
                'name' => $this->lostReporter->name,
            ] : null),
            'fine_invoice' => $this->whenLoaded('fineInvoice', fn () => $this->fineInvoice ? [
                'id' => $this->fineInvoice->id,
                'invoice_number' => $this->fineInvoice->invoice_number,
                'category' => $this->fineInvoice->category,
                'amount' => (float) $this->fineInvoice->amount,
                'amount_paid' => (float) $this->fineInvoice->amount_paid,
                'balance' => (float) $this->fineInvoice->balance,
                'status' => $this->fineInvoice->status,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
