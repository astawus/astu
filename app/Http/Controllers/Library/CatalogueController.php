<?php

namespace App\Http\Controllers\Library;

use App\Http\Controllers\Controller;
use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\LibraryTitle;
use App\Models\School;
use App\Models\Student;
use App\Services\LibraryService;
use App\Support\Code128Barcode;
use App\Support\QrCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CatalogueController extends Controller
{
    public function index(Request $request): View
    {
        $this->schoolId();

        $query = LibraryTitle::query()
            ->withCount([
                'copies as total_copies_count',
                'copies as available_copies_count' => fn ($copies) => $copies->where('status', LibraryCopy::STATUS_AVAILABLE),
            ]);

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($titles) use ($search) {
                $titles->where('title', 'like', "%{$search}%")
                    ->orWhere('author', 'like', "%{$search}%")
                    ->orWhere('isbn', 'like', "%{$search}%")
                    ->orWhere('publisher', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        if ($category = $request->string('category')->toString()) {
            $query->where('category', $category);
        }

        $student = Student::query()->where('user_id', $request->user()->id)->first();

        $myLoans = $student
            ? LibraryLoan::query()
                ->with(['copy.title'])
                ->where('student_id', $student->id)
                ->where('status', LibraryLoan::STATUS_BORROWED)
                ->orderBy('due_date')
                ->get()
            : collect();

        return view('library.index', [
            'titles' => $query->orderBy('title')->paginate(12)->withQueryString(),
            'categories' => LibraryTitle::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'myLoans' => $myLoans,
            'canManageCatalogue' => $request->user()->hasPermission('library.catalogue.manage'),
            'canManageLoans' => $request->user()->hasPermission('library.loans.manage'),
        ]);
    }

    public function manage(Request $request): View
    {
        $this->schoolId();

        $titles = LibraryTitle::query()
            ->with(['copies' => fn ($copies) => $copies->orderBy('barcode')])
            ->withCount('copies')
            ->orderBy('title')
            ->get();

        return view('library.catalogue', [
            'titles' => $titles,
            'totalCopies' => $titles->sum('copies_count'),
            'availableCopies' => $titles->sum(fn (LibraryTitle $title) => $title->copies->where('status', LibraryCopy::STATUS_AVAILABLE)->count()),
        ]);
    }

    public function storeTitle(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:150'],
            'publisher' => ['nullable', 'string', 'max:150'],
            'isbn' => ['nullable', 'string', 'max:40'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
            'loan_days' => ['nullable', 'integer', 'min:1', 'max:120'],
            'max_renews' => ['nullable', 'integer', 'min:0', 'max:10'],
            'fine_per_day' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'replacement_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'accrue_fines_daily' => ['nullable', 'boolean'],
        ]);

        $title = LibraryTitle::query()->create([
            'school_id' => $schoolId,
            'title' => $data['title'],
            'author' => $this->nullableTrim($data['author'] ?? null),
            'publisher' => $this->nullableTrim($data['publisher'] ?? null),
            'isbn' => $this->nullableTrim($data['isbn'] ?? null),
            'category' => $this->nullableTrim($data['category'] ?? null),
            'description' => $this->nullableTrim($data['description'] ?? null),
            'loan_days' => (int) ($data['loan_days'] ?? 14),
            'max_renews' => (int) ($data['max_renews'] ?? 2),
            'fine_per_day' => (float) ($data['fine_per_day'] ?? 5),
            'replacement_fee' => (float) ($data['replacement_fee'] ?? 0),
            'accrue_fines_daily' => $request->boolean('accrue_fines_daily'),
        ]);

        $this->audit('library.title_created', $title, "Library title {$title->title} added");

        return redirect()->route('library.catalogue.index')->with('success', 'Library title added to the catalogue.');
    }

    public function destroyTitle(LibraryTitle $title): RedirectResponse
    {
        $this->ensureTenant($title);

        if ($title->copies()->exists()) {
            return back()->with('error', 'Remove all copies before deleting this title.');
        }

        $titleName = $title->title;
        $title->delete();

        $this->audit('library.title_deleted', $title, "Library title {$titleName} removed");

        return back()->with('success', 'Library title removed.');
    }

    public function storeCopy(Request $request, LibraryTitle $title, LibraryService $library): RedirectResponse
    {
        $this->ensureTenant($title);
        $schoolId = $this->schoolId();

        $request->merge(['barcode' => strtoupper(trim((string) $request->input('barcode')))]);

        $data = $request->validate([
            'barcode' => [
                'nullable',
                'string',
                'max:60',
                'regex:/^[A-Z0-9._-]+$/',
                Rule::unique('library_copies', 'barcode')->where('school_id', $schoolId),
            ],
            'shelf_location' => ['nullable', 'string', 'max:80'],
        ]);

        $barcode = $data['barcode'] ?? null;

        if ($barcode === null || $barcode === '') {
            $school = School::query()->findOrFail($schoolId);
            $barcode = $library->generateBarcode($school);
        }

        $copy = LibraryCopy::query()->create([
            'school_id' => $schoolId,
            'library_title_id' => $title->id,
            'barcode' => $barcode,
            'status' => LibraryCopy::STATUS_AVAILABLE,
            'shelf_location' => $this->nullableTrim($data['shelf_location'] ?? null),
        ]);

        $this->audit('library.copy_added', $copy, "Library copy {$copy->barcode} added for {$title->title}");

        return back()->with('success', "Copy {$copy->barcode} added.");
    }

    public function destroyCopy(LibraryCopy $copy): RedirectResponse
    {
        $this->ensureTenant($copy);

        if ($copy->status === LibraryCopy::STATUS_ON_LOAN || $copy->activeLoan()->exists()) {
            return back()->with('error', 'This copy is currently on loan and cannot be deleted.');
        }

        if ($copy->loans()->exists()) {
            return back()->with('error', 'This copy has loan history and cannot be deleted.');
        }

        $barcode = $copy->barcode;
        $copy->delete();

        $this->audit('library.copy_deleted', $copy, "Library copy {$barcode} removed");

        return back()->with('success', 'Library copy removed.');
    }

    public function updateCopyStatus(Request $request, LibraryCopy $copy, LibraryService $library): RedirectResponse
    {
        $this->ensureTenant($copy);

        $data = $request->validate([
            'status' => ['required', Rule::in(LibraryCopy::MANUAL_STATUSES)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $oldStatus = $copy->status;
        $oldLabel = $copy->statusLabel();

        try {
            $result = $library->updateCopyStatus($copy, $data['status'], $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        $updated = $result['copy'];
        $loan = $result['loan'];
        $fine = $result['fine'];
        $invoice = $result['invoice'];
        $note = $this->nullableTrim($data['note'] ?? null);

        $this->audit(
            'library.copy_status_changed',
            $updated,
            "Library copy {$updated->barcode} changed from {$oldLabel} to {$updated->statusLabel()}"
                .($note ? ": {$note}" : ''),
            ['status' => $oldStatus],
            ['status' => $updated->status],
        );

        if ($loan) {
            $this->audit(
                'library.loan_marked_lost',
                $loan,
                "Active loan for library copy {$updated->barcode} marked lost",
            );

            if ($invoice) {
                $invoiceVerb = $result['invoice_created'] ? 'created' : 'updated';

                $this->audit(
                    'library.fine_invoiced',
                    $invoice,
                    "Library fine invoice {$invoice->invoice_number} {$invoiceVerb} for {$fine} ETB",
                );

                $parts = [];

                if ($result['late_fine'] > 0) {
                    $parts[] = 'late fine '.number_format($result['late_fine'], 2).' ETB';
                }

                if ($result['replacement_fee'] > 0) {
                    $parts[] = 'replacement fee '.number_format($result['replacement_fee'], 2).' ETB';
                }

                $breakdown = $parts !== [] ? ' ('.implode(' + ', $parts).')' : '';

                return back()->with(
                    'success',
                    "Copy {$updated->barcode} marked lost and its active loan closed. A fine of "
                        .number_format($fine, 2)." ETB{$breakdown} was added to invoice {$invoice->invoice_number} (pending manual payment verification).",
                );
            }

            return back()->with('success', "Copy {$updated->barcode} marked lost and its active loan closed. No late fine was charged.");
        }

        return back()->with('success', "Copy {$updated->barcode} marked {$updated->statusLabel()}.");
    }

    public function labelsPdf(Request $request): Response
    {
        $this->schoolId();

        $data = $request->validate([
            'title_id' => ['nullable', 'integer'],
        ]);

        $title = null;

        if (! empty($data['title_id'])) {
            $title = LibraryTitle::query()->findOrFail((int) $data['title_id']);
        }

        $copies = LibraryCopy::query()
            ->with('title')
            ->when($title, fn ($query) => $query->where('library_title_id', $title->id))
            ->orderBy('barcode')
            ->get();

        abort_if($copies->isEmpty(), 404, 'No library copies match this label sheet.');

        $labels = $copies->map(fn (LibraryCopy $copy) => [
            'copy' => $copy,
            'title' => $copy->title,
            'barcodeSvg' => new HtmlString(Code128Barcode::svg($copy->barcode, 1, 36)),
            'qrSvg' => new HtmlString(QrCode::svg('IEMS:CP:'.$copy->id, 2)),
        ]);

        $pdf = Pdf::loadView('library.pdf.labels', [
            'labels' => $labels,
            'school' => $this->currentSchool(),
            'titleFilter' => $title,
            'generatedAt' => now(),
        ])->setPaper('a4');

        return $pdf->download('library-labels-'.now()->format('Ymd-His').'.pdf');
    }

    public function label(LibraryCopy $copy): View
    {
        $this->ensureTenant($copy);

        $copy->load('title');

        return view('library.label', [
            'copy' => $copy,
            'title' => $copy->title,
            'barcodeSvg' => new HtmlString(Code128Barcode::svg($copy->barcode)),
            'qrSvg' => new HtmlString(QrCode::svg('IEMS:CP:'.$copy->id)),
        ]);
    }

    protected function nullableTrim(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
