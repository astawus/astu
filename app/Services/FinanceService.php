<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\FeeStructure;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FinanceService
{
    public function __construct(protected NotificationService $notifications) {}

    /**
     * Generate an unguessable, school-scoped invoice number.
     */
    public function nextInvoiceNumber(string $schoolCode, string $prefix = 'INV'): string
    {
        do {
            $number = sprintf(
                '%s-%s-%s-%s',
                strtoupper($prefix),
                strtoupper($schoolCode),
                now()->format('Ym'),
                strtoupper(Str::random(5)),
            );
        } while (Invoice::withoutGlobalScopes()->where('invoice_number', $number)->exists());

        return $number;
    }

    public function nextReceiptNumber(string $schoolCode): string
    {
        do {
            $number = sprintf('RCP-%s-%s-%s', strtoupper($schoolCode), now()->format('Ymd'), strtoupper(Str::random(5)));
        } while (Payment::withoutGlobalScopes()->where('receipt_number', $number)->exists());

        return $number;
    }

    /**
     * Bill every actively enrolled student for the fee structures of their grade.
     *
     * @return array{created: int, skipped: int}
     */
    public function generateInvoices(School $school, AcademicYear $year): array
    {
        $created = 0;
        $skipped = 0;

        $structures = FeeStructure::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('academic_year_id', $year->id)
            ->where('is_active', true)
            ->get();

        if ($structures->isEmpty()) {
            return ['created' => 0, 'skipped' => 0, 'reason' => 'No active fee structures exist for the selected academic year.'];
        }

        $enrollments = StudentEnrollment::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('academic_year_id', $year->id)
            ->where('status', 'active')
            ->with(['student', 'gradeLevel'])
            ->get();

        DB::transaction(function () use ($school, $year, $enrollments, $structures, &$created, &$skipped) {
            foreach ($enrollments as $enrollment) {
                $student = $enrollment->student;

                if (! $student || $student->status !== 'active') {
                    $skipped++;

                    continue;
                }

                $applicable = $structures->filter(fn (FeeStructure $structure) => $structure->grade_level_id === null
                    || (int) $structure->grade_level_id === (int) $enrollment->grade_level_id);

                foreach ($applicable as $structure) {
                    $exists = Invoice::withoutGlobalScopes()
                        ->where('school_id', $school->id)
                        ->where('student_id', $student->id)
                        ->where('fee_structure_id', $structure->id)
                        ->exists();

                    if ($exists) {
                        $skipped++;

                        continue;
                    }

                    Invoice::withoutGlobalScopes()->create([
                        'school_id' => $school->id,
                        'student_id' => $student->id,
                        'academic_year_id' => $year->id,
                        'fee_structure_id' => $structure->id,
                        'category' => 'school_fees',
                        'invoice_number' => $this->nextInvoiceNumber($school->code),
                        'description' => $structure->name,
                        'amount' => $structure->amount,
                        'amount_paid' => 0,
                        'balance' => $structure->amount,
                        'currency' => $structure->currency ?? 'ETB',
                        'due_date' => $structure->due_date?->toDateString() ?? $year->start_date->toDateString(),
                        'period_start' => $year->start_date->toDateString(),
                        'period_end' => $year->end_date->toDateString(),
                        'status' => 'unpaid',
                        'issued_by' => auth()->id(),
                    ]);

                    $created++;
                }
            }
        });

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Record a submitted payment awaiting finance verification.
     */
    public function recordPayment(Invoice $invoice, array $data, ?User $submitter = null): Payment
    {
        return DB::transaction(function () use ($invoice, $data, $submitter) {
            $payment = Payment::query()->create([
                'school_id' => $invoice->school_id,
                'invoice_id' => $invoice->id,
                'student_id' => $invoice->student_id,
                'amount' => $data['amount'],
                'method' => $data['method'],
                'provider_transaction_id' => $data['provider_transaction_id'] ?? null,
                'reference' => $data['reference'] ?? null,
                'payer_phone' => $data['payer_phone'] ?? null,
                'paid_at' => $data['paid_at'] ?? now(),
                'status' => 'pending',
                'notes' => $data['notes'] ?? null,
                'submitted_by' => $submitter?->id,
            ]);

            return $payment;
        });
    }

    /**
     * Verify a pending payment and recalculate its invoice from verified payments only.
     */
    public function verifyPayment(Payment $payment, User $verifier): Payment
    {
        $verified = DB::transaction(function () use ($payment, $verifier) {
            $payment = Payment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== 'pending') {
                throw ValidationException::withMessages(['payment' => 'Only pending payments can be verified.']);
            }

            $school = School::query()->find($payment->school_id);

            $payment->update([
                'status' => 'verified',
                'verified_by' => $verifier->id,
                'verified_at' => now(),
                'receipt_number' => $payment->receipt_number ?: $this->nextReceiptNumber($school?->code ?? 'IEMS'),
            ]);

            $invoice = Invoice::withoutGlobalScopes()->find($payment->invoice_id);
            $invoice?->recalculate();

            return $payment->fresh(['invoice', 'student', 'verifier']);
        });

        $this->notifications->notifyPaymentStatus($verified, 'verified');

        return $verified;
    }

    /**
     * Reject a pending payment without touching invoice balances.
     */
    public function rejectPayment(Payment $payment, User $verifier, string $reason): Payment
    {
        $rejected = DB::transaction(function () use ($payment, $verifier, $reason) {
            $payment = Payment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== 'pending') {
                throw ValidationException::withMessages(['payment' => 'Only pending payments can be rejected.']);
            }

            $payment->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'verified_by' => $verifier->id,
                'verified_at' => now(),
            ]);

            return $payment->fresh(['invoice', 'student', 'verifier']);
        });

        $this->notifications->notifyPaymentStatus($rejected, 'rejected', $reason);

        return $rejected;
    }

    /**
     * Clear the provider transaction reference on a rejected payment so it can be resubmitted.
     */
    public function releasePaymentReference(Payment $payment): string
    {
        $payment->refresh();

        if ($payment->status !== 'rejected') {
            throw ValidationException::withMessages([
                'payment' => 'Only rejected payments can have their provider transaction reference released.',
            ]);
        }

        $reference = $payment->provider_transaction_id;

        if (blank($reference)) {
            throw ValidationException::withMessages([
                'payment' => 'This payment has no provider transaction reference to release.',
            ]);
        }

        $payment->update(['provider_transaction_id' => null]);

        return (string) $reference;
    }
}
