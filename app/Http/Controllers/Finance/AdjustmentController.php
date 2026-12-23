<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\FeeType;
use App\Models\FinanceAdjustment;
use App\Models\Invoice;
use App\Models\Refund;
use App\Models\Scholarship;
use App\Models\Student;
use App\Services\FinanceAdjustmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdjustmentController extends Controller
{
    public function __construct(protected FinanceAdjustmentService $adjustments) {}

    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();

        $query = FinanceAdjustment::query()
            ->with(['student', 'academicYear', 'feeType', 'invoice', 'refund', 'scholarship', 'recorder']);

        if ($source = $request->string('source')->toString()) {
            $query->where('source', $source);
        }

        if ($direction = $request->string('direction')->toString()) {
            $query->where('direction', $direction);
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('reference_number', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($student) => $student
                        ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('student_number', 'like', "%{$search}%"));
            });
        }

        $base = FinanceAdjustment::query();
        $credits = (float) (clone $base)->where('direction', 'credit')->sum('amount');
        $debits = (float) (clone $base)->where('direction', 'debit')->sum('amount');

        return view('finance.adjustments.index', [
            'adjustments' => $query->latest('recorded_at')->latest('id')->paginate(20)->withQueryString(),
            'sources' => FinanceAdjustment::SOURCES,
            'directions' => FinanceAdjustment::DIRECTIONS,
            'refunds' => Refund::query()
                ->where('status', 'approved')
                ->whereDoesntHave('adjustment')
                ->with(['payment.student', 'payment.invoice'])
                ->latest()
                ->get(),
            'scholarships' => Scholarship::query()
                ->where('is_active', true)
                ->whereDoesntHave('adjustment')
                ->with(['student', 'feeType', 'academicYear'])
                ->latest()
                ->get(),
            'students' => Student::query()->where('status', 'active')->orderBy('first_name')->get(),
            'years' => AcademicYear::query()->orderByDesc('start_date')->get(),
            'feeTypes' => FeeType::query()->where('is_active', true)->orderBy('name')->get(),
            'invoices' => Invoice::query()->with('student')->latest()->limit(250)->get(),
            'stats' => [
                'total' => (clone $base)->count(),
                'credits' => $credits,
                'debits' => $debits,
                'net' => round($credits - $debits, 2),
            ],
            'canRecord' => $request->user()->hasPermission('finance.adjust'),
            'schoolId' => $schoolId,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'source' => ['required', Rule::in(array_keys(FinanceAdjustment::SOURCES))],
            'direction' => ['nullable', Rule::in(array_keys(FinanceAdjustment::DIRECTIONS))],
            'refund_id' => ['nullable', Rule::exists('refunds', 'id')->where('school_id', $schoolId)],
            'scholarship_id' => ['nullable', Rule::exists('scholarships', 'id')->where('school_id', $schoolId)],
            'student_id' => ['nullable', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            'academic_year_id' => ['nullable', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'fee_type_id' => ['nullable', Rule::exists('fee_types', 'id')->where('school_id', $schoolId)],
            'invoice_id' => ['nullable', Rule::exists('invoices', 'id')->where('school_id', $schoolId)],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $adjustment = $this->adjustments->record($schoolId, $data, $request->user());

        $this->audit(
            'finance.adjustment_recorded',
            $adjustment,
            "Adjustment {$adjustment->reference_number} recorded ({$adjustment->source}, {$adjustment->direction}, {$adjustment->amount} ETB)",
        );

        return redirect()->route('finance.adjustments.index')
            ->with('success', "Adjustment {$adjustment->reference_number} recorded. Payments, receipts and invoice balances remain unchanged; apply billing changes separately through the finance workflow.");
    }
}
