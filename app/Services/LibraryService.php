<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Invoice;
use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\LibraryTitle;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LibraryService
{
    public function __construct(protected FinanceService $finance) {}

    /**
     * Generate the next school-scoped library copy barcode.
     */
    public function generateBarcode(School $school): string
    {
        $prefix = 'LIB-'.strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $school->code)).'-';
        $sequence = 1;

        do {
            $barcode = $prefix.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
            $exists = LibraryCopy::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->where('barcode', $barcode)
                ->exists();
            $sequence++;
        } while ($exists);

        return $barcode;
    }

    /**
     * Issue an available copy to an active student.
     */
    public function issue(Student $student, LibraryCopy $copy, ?User $issuer = null, ?string $notes = null): LibraryLoan
    {
        return DB::transaction(function () use ($student, $copy, $issuer, $notes) {
            $copy = LibraryCopy::withoutGlobalScopes()->lockForUpdate()->findOrFail($copy->id);
            $student = Student::withoutGlobalScopes()->findOrFail($student->id);

            if ($copy->status !== LibraryCopy::STATUS_AVAILABLE) {
                throw ValidationException::withMessages([
                    'copy_code' => 'This copy is not available for lending ('.$copy->statusLabel().').',
                ]);
            }

            if ((int) $student->school_id !== (int) $copy->school_id || $student->status !== 'active' || $student->trashed()) {
                throw ValidationException::withMessages([
                    'student_id' => 'Select an active student from this school.',
                ]);
            }

            $title = LibraryTitle::withoutGlobalScopes()
                ->where('school_id', $copy->school_id)
                ->findOrFail($copy->library_title_id);

            $alreadyBorrowed = LibraryLoan::withoutGlobalScopes()
                ->where('school_id', $copy->school_id)
                ->where('student_id', $student->id)
                ->where('status', LibraryLoan::STATUS_BORROWED)
                ->whereHas('copy', fn ($query) => $query->withoutGlobalScopes()
                    ->where('school_id', $copy->school_id)
                    ->where('library_title_id', $title->id))
                ->exists();

            if ($alreadyBorrowed) {
                throw ValidationException::withMessages([
                    'copy_code' => 'This student already has an active loan for this title.',
                ]);
            }

            $borrowedAt = now();
            $loan = LibraryLoan::withoutGlobalScopes()->create([
                'school_id' => $copy->school_id,
                'library_copy_id' => $copy->id,
                'student_id' => $student->id,
                'issued_by' => $issuer?->id,
                'borrowed_at' => $borrowedAt,
                'due_date' => $borrowedAt->copy()->addDays(max(1, (int) $title->loan_days))->toDateString(),
                'status' => LibraryLoan::STATUS_BORROWED,
                'fine_amount' => 0,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            $copy->update(['status' => LibraryCopy::STATUS_ON_LOAN]);

            return $loan->fresh(['copy.title', 'student', 'issuer']);
        });
    }

    /**
     * Extend an active, non-overdue loan by the title's loan period.
     */
    public function renewLoan(LibraryLoan $loan): LibraryLoan
    {
        return DB::transaction(function () use ($loan) {
            $loan = LibraryLoan::withoutGlobalScopes()->lockForUpdate()->findOrFail($loan->id);

            if ($loan->status !== LibraryLoan::STATUS_BORROWED) {
                throw ValidationException::withMessages([
                    'loan' => 'Only active loans can be renewed.',
                ]);
            }

            $copy = LibraryCopy::withoutGlobalScopes()->findOrFail($loan->library_copy_id);
            $title = LibraryTitle::withoutGlobalScopes()->findOrFail($copy->library_title_id);

            if ($loan->isOverdue()) {
                throw ValidationException::withMessages([
                    'loan' => 'Overdue loans must be returned before they can be renewed.',
                ]);
            }

            $maxRenews = max(0, (int) $title->max_renews);

            if ($loan->renewal_count >= $maxRenews) {
                throw ValidationException::withMessages([
                    'loan' => "This loan has reached its renewal limit ({$maxRenews}).",
                ]);
            }

            $newDueDate = $loan->due_date->copy()->startOfDay()->addDays(max(1, (int) $title->loan_days));

            $loan->update([
                'due_date' => $newDueDate->toDateString(),
                'renewal_count' => $loan->renewal_count + 1,
                'last_renewed_at' => now(),
            ]);

            return $loan->fresh(['copy.title', 'student', 'issuer']);
        });
    }

    /**
     * Change a copy's availability status, closing an active loan when it is reported lost.
     *
     * @return array{copy: LibraryCopy, loan: ?LibraryLoan, fine: float, invoice: ?Invoice}
     */
    public function updateCopyStatus(LibraryCopy $copy, string $status, ?User $actor = null): array
    {
        if (! in_array($status, LibraryCopy::MANUAL_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => 'Select a valid copy status.',
            ]);
        }

        return DB::transaction(function () use ($copy, $status, $actor) {
            $copy = LibraryCopy::withoutGlobalScopes()->lockForUpdate()->findOrFail($copy->id);

            if ($copy->status === $status) {
                throw ValidationException::withMessages([
                    'status' => 'This copy is already marked '.$copy->statusLabel().'.',
                ]);
            }

            $title = LibraryTitle::withoutGlobalScopes()->findOrFail($copy->library_title_id);
            $activeLoan = LibraryLoan::withoutGlobalScopes()
                ->lockForUpdate()
                ->where('library_copy_id', $copy->id)
                ->where('status', LibraryLoan::STATUS_BORROWED)
                ->first();

            if ($activeLoan && $status !== LibraryCopy::STATUS_LOST) {
                $label = LibraryCopy::STATUSES[$status] ?? $status;

                throw ValidationException::withMessages([
                    'status' => "Return this copy before marking it as {$label}.",
                ]);
            }

            if (! $activeLoan) {
                $copy->update(['status' => $status]);

                return [
                    'copy' => $copy->fresh('title'),
                    'loan' => null,
                    'fine' => 0.0,
                    'invoice' => null,
                ];
            }

            $now = now();
            $daysLate = $activeLoan->daysOverdue($now);
            $invoice = $this->createFineInvoice($activeLoan, $title, $daysLate, $actor, 'copy marked lost');
            $fine = $invoice ? (float) $invoice->amount : 0.0;

            $activeLoan->update([
                'status' => LibraryLoan::STATUS_LOST,
                'lost_at' => $now,
                'lost_by' => $actor?->id,
                'fine_amount' => $fine,
                'fine_invoice_id' => $invoice?->id,
            ]);

            $copy->update(['status' => LibraryCopy::STATUS_LOST]);

            return [
                'copy' => $copy->fresh('title'),
                'loan' => $activeLoan->fresh(['copy.title', 'student', 'lostReporter', 'fineInvoice']),
                'fine' => $fine,
                'invoice' => $invoice,
            ];
        });
    }

    /**
     * Return a borrowed copy and invoice any late fine.
     *
     * @return array{loan: LibraryLoan, fine: float, invoice: ?Invoice}
     */
    public function returnLoan(LibraryLoan $loan, ?User $returner = null): array
    {
        return DB::transaction(function () use ($loan, $returner) {
            $loan = LibraryLoan::withoutGlobalScopes()->lockForUpdate()->findOrFail($loan->id);

            if ($loan->status !== LibraryLoan::STATUS_BORROWED) {
                throw ValidationException::withMessages([
                    'loan' => 'This loan has already been returned.',
                ]);
            }

            $copy = LibraryCopy::withoutGlobalScopes()->findOrFail($loan->library_copy_id);
            $title = LibraryTitle::withoutGlobalScopes()->findOrFail($copy->library_title_id);
            $returnedAt = now();
            $daysLate = $loan->daysOverdue($returnedAt);
            $invoice = $this->createFineInvoice($loan, $title, $daysLate, $returner);
            $fine = $invoice ? (float) $invoice->amount : 0.0;

            $loan->update([
                'status' => LibraryLoan::STATUS_RETURNED,
                'returned_at' => $returnedAt,
                'returned_by' => $returner?->id,
                'fine_amount' => $fine,
                'fine_invoice_id' => $invoice?->id,
            ]);

            if ($copy->status === LibraryCopy::STATUS_ON_LOAN) {
                $copy->update(['status' => LibraryCopy::STATUS_AVAILABLE]);
            }

            return [
                'loan' => $loan->fresh(['copy.title', 'student', 'returner', 'fineInvoice']),
                'fine' => $fine,
                'invoice' => $invoice,
            ];
        });
    }

    /**
     * Create an unpaid library_fine invoice when a loan is returned late or reported lost.
     */
    protected function createFineInvoice(
        LibraryLoan $loan,
        LibraryTitle $title,
        int $daysLate,
        ?User $handler = null,
        ?string $note = null,
    ): ?Invoice {
        $fine = round($daysLate * (float) $title->fine_per_day, 2);

        if ($daysLate <= 0 || $fine <= 0) {
            return null;
        }

        $school = School::query()->findOrFail($loan->school_id);
        $year = AcademicYear::withoutGlobalScopes()
            ->where('school_id', $loan->school_id)
            ->where('is_current', true)
            ->first();
        $resolvedAt = now();

        return Invoice::withoutGlobalScopes()->create([
            'school_id' => $loan->school_id,
            'student_id' => $loan->student_id,
            'academic_year_id' => $year?->id,
            'fee_structure_id' => null,
            'category' => 'library_fine',
            'invoice_number' => $this->finance->nextInvoiceNumber($school->code, 'LIB'),
            'description' => 'Library fine: '.$title->title.' ('.$daysLate.' day(s) late'.($note ? ', '.$note : '').')',
            'amount' => $fine,
            'amount_paid' => 0,
            'balance' => $fine,
            'currency' => 'ETB',
            'due_date' => $resolvedAt->toDateString(),
            'period_start' => $loan->borrowed_at?->toDateString(),
            'period_end' => $resolvedAt->toDateString(),
            'status' => 'unpaid',
            'issued_by' => $handler?->id,
        ]);
    }
}
