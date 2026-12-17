<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Section;
use App\Models\Student;
use App\Services\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    private const CATEGORIES = ['school_fees', 'lms', 'library_fine', 'other'];

    public function index(Request $request): View
    {
        $this->schoolId();

        $query = Invoice::query()
            ->with(['student.activeEnrollment.gradeLevel', 'student.activeEnrollment.section', 'feeStructure'])
            ->withCount('payments');

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($category = $request->string('category')->toString()) {
            $query->where('category', $category);
        }

        if ($request->filled('grade_level_id')) {
            $query->whereHas('student.enrollments', fn ($q) => $q
                ->where('grade_level_id', $request->integer('grade_level_id'))->where('status', 'active'));
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($student) => $student
                        ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('student_number', 'like', "%{$search}%"));
            });
        }

        $base = Invoice::query();
        $stats = [
            'billed' => (float) (clone $base)->sum('amount'),
            'collected' => (float) (clone $base)->sum('amount_paid'),
            'outstanding' => (float) (clone $base)->sum('balance'),
            'count' => (clone $base)->count(),
            'paid' => (clone $base)->where('status', 'paid')->count(),
            'unpaid' => (clone $base)->whereIn('status', ['unpaid', 'partial'])->count(),
        ];

        return view('finance.invoices.index', [
            'invoices' => $query->latest()->paginate(20)->withQueryString(),
            'stats' => $stats,
            'grades' => GradeLevel::query()->orderBy('level')->get(),
            'categories' => self::CATEGORIES,
            'collectionRate' => $stats['billed'] > 0 ? round($stats['collected'] / $stats['billed'] * 100, 1) : null,
        ]);
    }

    public function create(): View
    {
        $this->schoolId();

        return view('finance.invoices.create', [
            'students' => Student::query()->where('status', 'active')->orderBy('first_name')->get(),
            'grades' => GradeLevel::query()->orderBy('level')->get(),
            'sections' => Section::query()->with('gradeLevel')->orderBy('name')->get(),
            'feeTypes' => FeeType::query()->where('is_active', true)->orderBy('name')->get(),
            'years' => AcademicYear::query()->orderByDesc('start_date')->get(),
            'structures' => FeeStructure::query()->where('is_active', true)->with(['feeType', 'gradeLevel'])->orderBy('name')->get(),
            'categories' => self::CATEGORIES,
        ]);
    }

    public function store(Request $request, FinanceService $finance): RedirectResponse
    {
        $schoolId = $this->schoolId();
        $school = $this->currentSchool();

        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            'fee_structure_id' => ['nullable', Rule::exists('fee_structures', 'id')->where('school_id', $schoolId)],
            'academic_year_id' => ['nullable', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'description' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:10000000'],
            'due_date' => ['nullable', 'date'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
        ]);

        $academicYearId = $data['academic_year_id'] ?? null;
        $year = $academicYearId ? AcademicYear::query()->find($academicYearId) : null;

        $invoice = Invoice::query()->create([
            'school_id' => $schoolId,
            'student_id' => $data['student_id'],
            'academic_year_id' => $academicYearId,
            'fee_structure_id' => $data['fee_structure_id'] ?? null,
            'category' => $data['category'],
            'invoice_number' => $finance->nextInvoiceNumber($school?->code ?? 'IEMS'),
            'description' => $data['description'],
            'amount' => $data['amount'],
            'amount_paid' => 0,
            'balance' => $data['amount'],
            'currency' => 'ETB',
            'due_date' => $data['due_date'] ?? now()->addDays(14)->toDateString(),
            'period_start' => $data['period_start'] ?? $year?->start_date?->toDateString(),
            'period_end' => $data['period_end'] ?? $year?->end_date?->toDateString(),
            'status' => 'unpaid',
            'issued_by' => $request->user()->id,
        ]);

        $this->audit('finance.invoice_created', $invoice, "Invoice {$invoice->invoice_number} created");

        return redirect()->route('finance.invoices.show', $invoice)
            ->with('success', "Invoice {$invoice->invoice_number} created.");
    }

    public function show(Invoice $invoice): View
    {
        $this->ensureTenant($invoice);

        $invoice->load([
            'student.activeEnrollment.gradeLevel',
            'student.activeEnrollment.section',
            'student.guardians',
            'feeStructure.feeType',
            'payments.submittedBy',
            'payments.verifier',
        ]);

        return view('finance.invoices.show', [
            'invoice' => $invoice,
            'canManage' => auth()->user()->hasPermission('finance.manage'),
            'canVerify' => auth()->user()->hasPermission('finance.verify'),
        ]);
    }

    public function generate(Request $request, FinanceService $finance): RedirectResponse
    {
        $school = $this->currentSchool();
        abort_unless($school, 403);

        $data = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
        ]);

        $year = AcademicYear::query()->findOrFail($data['academic_year_id']);
        $result = $finance->generateInvoices($school, $year);

        $this->audit('finance.invoices_generated', null, "Invoice generation: {$result['created']} created, {$result['skipped']} skipped");

        if (($result['created'] ?? 0) === 0) {
            return back()->with('warning', $result['reason'] ?? 'No new invoices were generated. All matching students may already be billed for these structures.');
        }

        return back()->with('success', "{$result['created']} invoice(s) generated. {$result['skipped']} skipped because they already existed or the student was inactive.");
    }
}
