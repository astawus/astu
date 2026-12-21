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
use App\Support\Audit;
use Carbon\CarbonInterface;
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
     * @return array{copy: LibraryCopy, loan: ?LibraryLoan, fine: float, invoice: ?Invoice, invoice_created: bool, late_fine: float, replacement_fee: float}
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
                    'invoice_created' => false,
                    'late_fine' => 0.0,
                    'replacement_fee' => 0.0,
                ];
            }

            $now = now();
            $daysLate = $activeLoan->daysOverdue($now);
            $replacementFee = max(0.0, round((float) $title->replacement_fee, 2));
            $lateFine = $this->lateFineAmount($title, $daysLate);
            $assessment = $this->syncFineInvoice($activeLoan, $title, $daysLate, $replacementFee, $actor, 'copy marked lost');
            $invoice = $assessment['invoice'];
            $fine = $assessment['fine'];

            $activeLoan->update([
                'status' => LibraryLoan::STATUS_LOST,
                'lost_at' => $now,
                'lost_by' => $actor?->id,
                'fine_amount' => $fine,
                'fine_invoice_id' => $invoice?->id,
                'accrued_fine_days' => max((int) $activeLoan->accrued_fine_days, $daysLate),
            ]);

            $copy->update(['status' => LibraryCopy::STATUS_LOST]);

            return [
                'copy' => $copy->fresh('title'),
                'loan' => $activeLoan->fresh(['copy.title', 'student', 'lostReporter', 'fineInvoice']),
                'fine' => $fine,
                'invoice' => $invoice,
                'invoice_created' => $assessment['created'],
                'late_fine' => $lateFine,
                'replacement_fee' => $replacementFee,
            ];
        });
    }

    /**
     * Return a borrowed copy and invoice any late fine.
     *
     * @return array{loan: LibraryLoan, fine: float, invoice: ?Invoice, invoice_created: bool}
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
            $assessment = $this->syncFineInvoice($loan, $title, $daysLate, 0.0, $returner);
            $invoice = $assessment['invoice'];
            $fine = $assessment['fine'];

            $loan->update([
                'status' => LibraryLoan::STATUS_RETURNED,
                'returned_at' => $returnedAt,
                'returned_by' => $returner?->id,
                'fine_amount' => $fine,
                'fine_invoice_id' => $invoice?->id,
                'accrued_fine_days' => max((int) $loan->accrued_fine_days, $daysLate),
            ]);

            if ($copy->status === LibraryCopy::STATUS_ON_LOAN) {
                $copy->update(['status' => LibraryCopy::STATUS_AVAILABLE]);
            }

            return [
                'loan' => $loan->fresh(['copy.title', 'student', 'returner', 'fineInvoice']),
                'fine' => $fine,
                'invoice' => $invoice,
                'invoice_created' => $assessment['created'],
            ];
        });
    }

    /**
     * Accrue daily overdue fines for active loans of titles configured for daily accrual.
     * The linked fine invoice is updated in place so existing payments stay applied.
     *
     * @return array{processed: int, created: int, updated: int, total_fine: float, rows: array<int, array<string, mixed>>}
     */
    public function accrueOverdueFines(int $schoolId, bool $dryRun = false, ?CarbonInterface $asOf = null): array
    {
        $asOf = $asOf ?? now();
        $today = $asOf->copy()->startOfDay();

        $loans = LibraryLoan::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('status', LibraryLoan::STATUS_BORROWED)
            ->whereDate('due_date', '<', $today->toDateString())
            ->whereHas('copy', fn ($copy) => $copy->withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->whereHas('title', fn ($title) => $title->withoutGlobalScopes()
                    ->where('school_id', $schoolId)
                    ->where('accrue_fines_daily', true)))
            ->with([
                'copy' => fn ($query) => $query->withoutGlobalScopes(),
                'copy.title' => fn ($query) => $query->withoutGlobalScopes(),
                'student' => fn ($query) => $query->withoutGlobalScopes(),
            ])
            ->orderBy('id')
            ->get();

        $rows = [];
        $created = 0;
        $updated = 0;
        $totalFine = 0.0;

        foreach ($loans as $loan) {
            $daysLate = $loan->daysOverdue($asOf);

            if ($daysLate <= (int) $loan->accrued_fine_days) {
                continue;
            }

            $title = $loan->copy?->title;

            if (! $title || ! $title->accrue_fines_daily) {
                continue;
            }

            $fine = $this->lateFineAmount($title, $daysLate);

            if ($fine <= 0) {
                continue;
            }

            if ($dryRun) {
                $invoice = $loan->fine_invoice_id
                    ? Invoice::withoutGlobalScopes()
                        ->where('school_id', $schoolId)
                        ->find($loan->fine_invoice_id)
                    : null;

                $rows[] = [
                    'loan_id' => $loan->id,
                    'barcode' => $loan->copy?->barcode,
                    'student' => $loan->student?->fullName(),
                    'days' => $daysLate,
                    'previous_fine' => (float) ($invoice?->amount ?? $loan->fine_amount),
                    'fine' => $fine,
                    'invoice_number' => $invoice?->invoice_number,
                    'action' => $invoice ? 'would_update' : 'would_create',
                ];
                $totalFine += $fine;

                continue;
            }

            $result = DB::transaction(function () use ($loan, $asOf, $schoolId) {
                $fresh = LibraryLoan::withoutGlobalScopes()->lockForUpdate()->findOrFail($loan->id);

                if ($fresh->status !== LibraryLoan::STATUS_BORROWED) {
                    return null;
                }

                $copy = LibraryCopy::withoutGlobalScopes()->findOrFail($fresh->library_copy_id);
                $title = LibraryTitle::withoutGlobalScopes()->findOrFail($copy->library_title_id);
                $daysLate = $fresh->daysOverdue($asOf);

                if (! $title->accrue_fines_daily || $daysLate <= (int) $fresh->accrued_fine_days) {
                    return null;
                }

                $assessment = $this->syncFineInvoice($fresh, $title, $daysLate, 0.0, null, 'daily accrual');
                $invoice = $assessment['invoice'];

                if (! $invoice) {
                    return null;
                }

                $old = [
                    'accrued_fine_days' => (int) $fresh->accrued_fine_days,
                    'fine_amount' => (float) $fresh->fine_amount,
                ];

                $fresh->update([
                    'fine_amount' => $assessment['fine'],
                    'fine_invoice_id' => $invoice->id,
                    'accrued_fine_days' => $daysLate,
                ]);

                Audit::log(
                    'library.fine_accrued',
                    $fresh,
                    "Daily library fine accrued for copy {$copy->barcode}: {$daysLate} overdue day(s), ".number_format($assessment['fine'], 2).' ETB total',
                    $old,
                    [
                        'accrued_fine_days' => $daysLate,
                        'fine_amount' => $assessment['fine'],
                        'invoice_id' => $invoice->id,
                    ],
                    $schoolId,
                );

                return [
                    'loan_id' => $fresh->id,
                    'barcode' => $copy->barcode,
                    'student' => $fresh->student?->fullName(),
                    'days' => $daysLate,
                    'previous_fine' => $assessment['previous_fine'],
                    'fine' => $assessment['fine'],
                    'invoice_number' => $invoice->invoice_number,
                    'action' => $assessment['created'] ? 'created' : 'updated',
                ];
            });

            if (! $result) {
                continue;
            }

            $rows[] = $result;
            $totalFine += $result['fine'];

            if ($result['action'] === 'created') {
                $created++;
            } else {
                $updated++;
            }
        }

        return [
            'processed' => count($rows),
            'created' => $created,
            'updated' => $updated,
            'total_fine' => round($totalFine, 2),
            'rows' => $rows,
        ];
    }

    /**
     * Create or update one unpaid library_fine invoice for a loan assessment.
     *
     * @return array{invoice: ?Invoice, fine: float, created: bool, previous_fine: float}
     */
    protected function syncFineInvoice(
        LibraryLoan $loan,
        LibraryTitle $title,
        int $daysLate,
        float $replacementFee = 0.0,
        ?User $handler = null,
        ?string $note = null,
    ): array {
        $daysLate = max(0, $daysLate);
        $replacementFee = max(0.0, round($replacementFee, 2));
        $fine = round($this->lateFineAmount($title, $daysLate) + $replacementFee, 2);

        if ($fine <= 0) {
            return ['invoice' => null, 'fine' => 0.0, 'created' => false, 'previous_fine' => 0.0];
        }

        $description = $this->fineDescription($title, $daysLate, $replacementFee, $note);
        $existing = $loan->fine_invoice_id
            ? Invoice::withoutGlobalScopes()
                ->where('school_id', $loan->school_id)
                ->lockForUpdate()
                ->find($loan->fine_invoice_id)
            : null;

        if ($existing) {
            $previous = (float) $existing->amount;
            $existing->update([
                'amount' => $fine,
                'description' => $description,
            ]);
            $existing->recalculate();

            return [
                'invoice' => $existing->fresh(),
                'fine' => $fine,
                'created' => false,
                'previous_fine' => $previous,
            ];
        }

        $school = School::query()->findOrFail($loan->school_id);
        $year = AcademicYear::withoutGlobalScopes()
            ->where('school_id', $loan->school_id)
            ->where('is_current', true)
            ->first();
        $resolvedAt = now();

        $invoice = Invoice::withoutGlobalScopes()->create([
            'school_id' => $loan->school_id,
            'student_id' => $loan->student_id,
            'academic_year_id' => $year?->id,
            'fee_structure_id' => null,
            'category' => 'library_fine',
            'invoice_number' => $this->finance->nextInvoiceNumber($school->code, 'LIB'),
            'description' => $description,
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

        return [
            'invoice' => $invoice,
            'fine' => $fine,
            'created' => true,
            'previous_fine' => 0.0,
        ];
    }

    protected function lateFineAmount(LibraryTitle $title, int $daysLate): float
    {
        if ($daysLate <= 0) {
            return 0.0;
        }

        return round($daysLate * max(0.0, (float) $title->fine_per_day), 2);
    }

    protected function fineDescription(LibraryTitle $title, int $daysLate, float $replacementFee, ?string $note): string
    {
        $parts = [];

        if ($daysLate > 0) {
            $parts[] = "{$daysLate} day(s) late";
        }

        if ($replacementFee > 0) {
            $parts[] = 'replacement fee '.number_format($replacementFee, 2).' ETB';
        }

        if ($note !== null && trim($note) !== '') {
            $parts[] = trim($note);
        }

        return 'Library fine: '.$title->title.($parts !== [] ? ' ('.implode(', ', $parts).')' : '');
    }
}
