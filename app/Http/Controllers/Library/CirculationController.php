<?php

namespace App\Http\Controllers\Library;

use App\Http\Controllers\Controller;
use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\Student;
use App\Services\LibraryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CirculationController extends Controller
{
    public function index(Request $request): View
    {
        $this->schoolId();

        $activeLoans = LibraryLoan::query()
            ->with(['copy.title', 'student', 'issuer'])
            ->where('status', LibraryLoan::STATUS_BORROWED)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        $returnedLoans = LibraryLoan::query()
            ->with(['copy.title', 'student', 'returner', 'lostReporter', 'fineInvoice'])
            ->whereIn('status', [LibraryLoan::STATUS_RETURNED, LibraryLoan::STATUS_LOST])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $availableCopies = LibraryCopy::query()
            ->with('title')
            ->where('status', LibraryCopy::STATUS_AVAILABLE)
            ->orderBy('barcode')
            ->get();

        return view('library.circulation', [
            'activeLoans' => $activeLoans,
            'overdueLoans' => $activeLoans->filter(fn (LibraryLoan $loan) => $loan->isOverdue())->values(),
            'returnedLoans' => $returnedLoans,
            'availableCopies' => $availableCopies,
            'students' => Student::query()->where('status', 'active')->orderBy('first_name')->orderBy('last_name')->get(),
            'stats' => [
                'active' => $activeLoans->count(),
                'overdue' => $activeLoans->filter(fn (LibraryLoan $loan) => $loan->isOverdue())->count(),
                'available' => $availableCopies->count(),
                'total' => LibraryCopy::query()->count(),
            ],
            'canViewFinance' => $request->user()->hasPermission('finance.view'),
        ]);
    }

    public function issue(Request $request, LibraryService $library): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', $schoolId)->whereNull('deleted_at')],
            'copy_code' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $copy = $this->resolveCopy($data['copy_code']);

        if (! $copy) {
            return back()->withInput()->withErrors(['copy_code' => 'No library copy matches this barcode or QR code.']);
        }

        $student = Student::query()->findOrFail($data['student_id']);

        $loan = $library->issue($student, $copy, $request->user(), $data['notes'] ?? null);

        $this->audit(
            'library.loan_issued',
            $loan,
            "Library copy {$loan->copy?->barcode} issued to {$student->fullName()} (due {$loan->due_date->toDateString()})",
        );

        return redirect()
            ->route('library.circulation.index')
            ->with('success', "Copy {$loan->copy?->barcode} issued to {$student->fullName()}. Due ".$loan->due_date->format('d M Y').'.');
    }

    public function renewLoan(Request $request, LibraryLoan $loan, LibraryService $library): RedirectResponse
    {
        $this->ensureTenant($loan);

        $oldDueDate = $loan->due_date?->toDateString();

        try {
            $renewed = $library->renewLoan($loan);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        $this->audit(
            'library.loan_renewed',
            $renewed,
            "Library loan for copy {$renewed->copy?->barcode} renewed to {$renewed->due_date->format('Y-m-d')} ({$renewed->renewal_count} renewal(s))",
            ['due_date' => $oldDueDate],
            ['due_date' => $renewed->due_date->toDateString(), 'renewal_count' => $renewed->renewal_count],
        );

        return back()->with(
            'success',
            "Loan renewed. New due date: {$renewed->due_date->format('d M Y')} "
                ."({$renewed->renewal_count} of ".max(0, (int) $renewed->copy?->title?->max_renews).' renewal(s) used).',
        );
    }

    public function returnLoan(Request $request, LibraryLoan $loan, LibraryService $library): RedirectResponse
    {
        $this->ensureTenant($loan);

        if ($loan->status !== LibraryLoan::STATUS_BORROWED) {
            return back()->with('error', 'This loan is no longer active ('.$loan->statusLabel().').');
        }

        try {
            $result = $library->returnLoan($loan, $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        $returned = $result['loan'];
        $fine = $result['fine'];
        $invoice = $result['invoice'];

        $this->audit(
            'library.loan_returned',
            $returned,
            "Library copy {$returned->copy?->barcode} returned"
                .($fine > 0 ? " with late fine {$fine} ETB" : ''),
        );

        if ($invoice) {
            $invoiceVerb = $result['invoice_created'] ? 'created' : 'updated';

            $this->audit(
                'library.fine_invoiced',
                $invoice,
                "Library fine invoice {$invoice->invoice_number} {$invoiceVerb} for {$fine} ETB",
            );

            return back()->with(
                'success',
                'Copy returned. A late fine of '.number_format($fine, 2)." ETB was added to invoice {$invoice->invoice_number} (pending manual payment verification).",
            );
        }

        return back()->with('success', 'Copy returned on time. No fine was charged.');
    }

    protected function resolveCopy(string $code): ?LibraryCopy
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        if (str_starts_with(strtoupper($code), 'IEMS:CP:')) {
            $id = (int) substr($code, 8);

            return $id > 0 ? LibraryCopy::query()->find($id) : null;
        }

        return LibraryCopy::query()
            ->whereRaw('UPPER(barcode) = ?', [strtoupper($code)])
            ->first();
    }
}
