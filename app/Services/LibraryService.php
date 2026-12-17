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
            $dueDay = $loan->due_date->copy()->startOfDay();
            $returnDay = $returnedAt->copy()->startOfDay();
            $daysLate = $returnDay->gt($dueDay) ? (int) $dueDay->diffInDays($returnDay) : 0;
            $fine = round($daysLate * (float) $title->fine_per_day, 2);

            $school = School::query()->findOrFail($loan->school_id);
            $year = AcademicYear::withoutGlobalScopes()
                ->where('school_id', $loan->school_id)
                ->where('is_current', true)
                ->first();

            $invoice = null;

            if ($fine > 0) {
                $invoice = Invoice::withoutGlobalScopes()->create([
                    'school_id' => $loan->school_id,
                    'student_id' => $loan->student_id,
                    'academic_year_id' => $year?->id,
                    'fee_structure_id' => null,
                    'category' => 'library_fine',
                    'invoice_number' => $this->finance->nextInvoiceNumber($school->code, 'LIB'),
                    'description' => 'Library fine: '.$title->title.' ('.$daysLate.' day(s) late)',
                    'amount' => $fine,
                    'amount_paid' => 0,
                    'balance' => $fine,
                    'currency' => 'ETB',
                    'due_date' => $returnedAt->toDateString(),
                    'period_start' => $loan->borrowed_at?->toDateString(),
                    'period_end' => $returnedAt->toDateString(),
                    'status' => 'unpaid',
                    'issued_by' => $returner?->id,
                ]);
            }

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
}
