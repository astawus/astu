<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\FeeExemption;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FeeController extends Controller
{
    public const CATEGORIES = ['admission', 'tuition', 'registration', 'examination', 'laboratory', 'library', 'transport', 'boarding', 'uniform', 'lms', 'other'];

    public function index(Request $request): View
    {
        $this->schoolId();

        $years = AcademicYear::query()->orderByDesc('start_date')->get();
        $year = $request->integer('academic_year_id')
            ? $years->firstWhere('id', $request->integer('academic_year_id'))
            : ($years->firstWhere('is_current', true) ?? $years->first());

        $structures = FeeStructure::query()
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->with(['feeType', 'gradeLevel'])
            ->orderBy('name')
            ->get();

        return view('finance.fees.index', [
            'years' => $years,
            'year' => $year,
            'feeTypes' => FeeType::query()->withCount('structures')->orderBy('name')->get(),
            'structures' => $structures,
            'grades' => GradeLevel::query()->orderBy('level')->get(),
            'categories' => self::CATEGORIES,
            'lmsFee' => (float) $this->currentSchool()?->setting('lms_access_fee', 500),
            'summary' => [
                'billed' => (float) Invoice::query()->where('category', 'school_fees')->sum('amount'),
                'collected' => (float) Invoice::query()->where('category', 'school_fees')->sum('amount_paid'),
                'invoices' => Invoice::query()->where('category', 'school_fees')->count(),
                'pending_payments' => Payment::query()->where('status', 'pending')->count(),
                'lms_billed' => (float) Invoice::query()->where('category', 'lms')->sum('amount'),
                'lms_collected' => (float) Invoice::query()->where('category', 'lms')->sum('amount_paid'),
                'optional_billed' => (float) Invoice::query()->where('category', 'optional_course')->sum('amount'),
                'optional_collected' => (float) Invoice::query()->where('category', 'optional_course')->sum('amount_paid'),
            ],
        ]);
    }

    public function exemptions(Request $request): View
    {
        $school = $this->currentSchool();
        $schoolId = $this->schoolId();

        abort_unless($school, 403);

        return view('finance.exemptions.index', [
            'exemptions' => FeeExemption::query()
                ->with(['student', 'academicYear', 'approver'])
                ->latest()
                ->paginate(20)
                ->withQueryString(),
            'students' => Student::query()->where('status', 'active')->orderBy('first_name')->get(),
            'years' => AcademicYear::query()->orderByDesc('start_date')->get(),
            'categories' => FeeExemption::CATEGORIES,
            'canManage' => $request->user()->hasPermission('finance.manage'),
            'school' => $school,
        ]);
    }

    public function storeExemption(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            'academic_year_id' => ['nullable', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'fee_category' => ['required', Rule::in(FeeExemption::CATEGORIES)],
            'reason' => ['required', 'string', 'max:500'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
        ]);

        $exemption = FeeExemption::query()->create([
            ...$data,
            'school_id' => $schoolId,
            'is_active' => true,
            'approved_by' => $request->user()->id,
        ]);

        $this->audit('finance.fee_exemption_created', $exemption, "Fee exemption ({$exemption->fee_category}) recorded");

        return back()->with('success', 'Fee exemption recorded. Invoices are not altered retroactively; new billing respects the exemption.');
    }

    public function toggleExemption(Request $request, FeeExemption $feeExemption): RedirectResponse
    {
        $this->ensureTenant($feeExemption);

        $feeExemption->update(['is_active' => ! $feeExemption->is_active]);

        $status = $feeExemption->is_active ? 'active' : 'inactive';
        $this->audit('finance.fee_exemption_status_changed', $feeExemption, "Fee exemption marked {$status}");

        return back()->with('success', "Fee exemption marked {$status}.");
    }

    public function destroyExemption(FeeExemption $feeExemption): RedirectResponse
    {
        $this->ensureTenant($feeExemption);

        $feeExemption->delete();

        $this->audit('finance.fee_exemption_deleted', null, 'Fee exemption deleted');

        return back()->with('success', 'Fee exemption removed.');
    }

    public function storeType(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:40', Rule::unique('fee_types', 'code')->where('school_id', $schoolId)],
            'category' => ['required', Rule::in(self::CATEGORIES)],
        ]);

        $type = FeeType::query()->create([
            ...$data,
            'school_id' => $schoolId,
            'is_active' => true,
        ]);

        $this->audit('finance.fee_type_created', $type, "Fee type {$type->name} created");

        return back()->with('success', 'Fee type created.');
    }

    public function storeStructure(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'fee_type_id' => ['required', Rule::exists('fee_types', 'id')->where('school_id', $schoolId)],
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'grade_level_id' => ['nullable', Rule::exists('grade_levels', 'id')->where('school_id', $schoolId)],
            'name' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'billing_period' => ['required', Rule::in(['once', 'monthly', 'termly', 'annual'])],
            'due_date' => ['nullable', 'date'],
            'effective_date' => ['nullable', 'date'],
        ]);

        $structure = FeeStructure::query()->create([
            ...$data,
            'school_id' => $schoolId,
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        $this->audit('finance.fee_structure_created', $structure, "Fee structure {$structure->name} created");

        return back()->with('success', 'Fee structure created. Generate invoices from the invoices screen to bill students.');
    }

    public function updateType(Request $request, FeeType $feeType): RedirectResponse
    {
        $this->ensureTenant($feeType);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:40', Rule::unique('fee_types', 'code')->where('school_id', $schoolId)->ignore($feeType->id)],
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $feeType->update([
            'name' => $data['name'],
            'code' => $data['code'],
            'category' => $data['category'],
            'is_active' => $request->boolean('is_active'),
        ]);

        $this->audit('finance.fee_type_updated', $feeType, "Fee type {$feeType->name} updated");

        return back()->with('success', 'Fee type updated.');
    }

    public function destroyType(FeeType $feeType): RedirectResponse
    {
        $this->ensureTenant($feeType);

        if ($feeType->structures()->withoutGlobalScopes()->where('school_id', $feeType->school_id)->exists()) {
            return back()->with('error', 'Delete or move the fee structures that use this fee type first.');
        }

        $name = $feeType->name;
        $feeType->delete();

        $this->audit('finance.fee_type_deleted', $feeType, "Fee type {$name} deleted");

        return back()->with('success', "Fee type {$name} deleted.");
    }

    public function updateStructure(Request $request, FeeStructure $feeStructure): RedirectResponse
    {
        $this->ensureTenant($feeStructure);
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'fee_type_id' => ['required', Rule::exists('fee_types', 'id')->where('school_id', $schoolId)],
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'grade_level_id' => ['nullable', Rule::exists('grade_levels', 'id')->where('school_id', $schoolId)],
            'name' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'billing_period' => ['required', Rule::in(['once', 'monthly', 'termly', 'annual'])],
            'due_date' => ['nullable', 'date'],
            'effective_date' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $feeStructure->update([
            'fee_type_id' => $data['fee_type_id'],
            'academic_year_id' => $data['academic_year_id'],
            'grade_level_id' => $data['grade_level_id'] ?? null,
            'name' => $data['name'],
            'amount' => $data['amount'],
            'billing_period' => $data['billing_period'],
            'due_date' => $data['due_date'] ?? null,
            'effective_date' => $data['effective_date'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        $this->audit('finance.fee_structure_updated', $feeStructure, "Fee structure {$feeStructure->name} updated");

        return back()->with('success', 'Fee structure updated.');
    }

    public function destroyStructure(FeeStructure $feeStructure): RedirectResponse
    {
        $this->ensureTenant($feeStructure);

        if (Invoice::withoutGlobalScopes()->where('school_id', $feeStructure->school_id)->where('fee_structure_id', $feeStructure->id)->exists()) {
            return back()->with('error', 'This fee structure is linked to existing invoices. Deactivate it instead of deleting it so billing history stays intact.');
        }

        $name = $feeStructure->name;
        $feeStructure->delete();

        $this->audit('finance.fee_structure_deleted', $feeStructure, "Fee structure {$name} deleted");

        return back()->with('success', "Fee structure {$name} deleted.");
    }

    public function reports(Request $request): View
    {
        $this->schoolId();

        $years = AcademicYear::query()->orderByDesc('start_date')->get();
        $year = $request->integer('academic_year_id')
            ? $years->firstWhere('id', $request->integer('academic_year_id'))
            : ($years->firstWhere('is_current', true) ?? $years->first());

        $invoices = Invoice::query()
            ->when($year, fn ($q) => $q->where(fn ($inner) => $inner->where('academic_year_id', $year->id)->orWhereNull('academic_year_id')))
            ->with('student')
            ->get();

        $byCategory = $invoices->groupBy('category')->map(fn ($group) => [
            'category' => $group->first()->category,
            'billed' => (float) $group->sum('amount'),
            'collected' => (float) $group->sum('amount_paid'),
            'outstanding' => (float) $group->sum('balance'),
            'count' => $group->count(),
        ])->values();

        $byGrade = $invoices->groupBy(fn (Invoice $invoice) => $invoice->student?->activeEnrollment?->gradeLevel?->name ?? 'Unassigned')
            ->map(fn ($group, $grade) => [
                'grade' => $grade,
                'billed' => (float) $group->sum('amount'),
                'collected' => (float) $group->sum('amount_paid'),
                'outstanding' => (float) $group->sum('balance'),
            ])->values();

        $methods = Payment::query()
            ->where('status', 'verified')
            ->when($year, fn ($q) => $q->whereHas('invoice', fn ($inner) => $inner->where('academic_year_id', $year->id)))
            ->select('method', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as total'))
            ->groupBy('method')
            ->get();

        $verifiedPayments = Payment::query()
            ->where('status', 'verified')
            ->when($year, fn ($q) => $q->whereHas('invoice', fn ($inner) => $inner->where('academic_year_id', $year->id)))
            ->with(['student', 'invoice'])
            ->get();

        $isRegistration = fn (Invoice $invoice): bool => $invoice->fee_category === 'registration';
        $isLms = fn (Invoice $invoice): bool => $invoice->category === 'lms';
        $isOptional = fn (Invoice $invoice): bool => $invoice->category === 'optional_course';
        $isSchoolFee = fn (Invoice $invoice): bool => $invoice->category === 'school_fees' && ! $isRegistration($invoice);

        $revenue = [
            'school_fees' => (float) $invoices->filter($isSchoolFee)->sum('amount'),
            'lms' => (float) $invoices->filter($isLms)->sum('amount'),
            'optional_course' => (float) $invoices->filter($isOptional)->sum('amount'),
            'registration' => (float) $invoices->filter($isRegistration)->sum('amount'),
            'other' => (float) $invoices->reject(fn (Invoice $invoice): bool => $isSchoolFee($invoice)
                || $isLms($invoice)
                || $isOptional($invoice)
                || $isRegistration($invoice))->sum('amount'),
        ];
        $revenue['total'] = round(array_sum($revenue), 2);

        $discountTotal = (float) $invoices->sum('discount_amount');
        $scholarshipTotal = (float) $invoices->sum('scholarship_amount');

        $refunds = Refund::query()
            ->whereHas('payment', fn ($q) => $q->when($year, fn ($inner) => $inner->whereHas('invoice', fn ($inv) => $inv->where('academic_year_id', $year->id))))
            ->get();

        $refundSummary = [
            'pending_count' => $refunds->where('status', 'pending')->count(),
            'pending_amount' => round((float) $refunds->where('status', 'pending')->sum('amount'), 2),
            'approved_count' => $refunds->where('status', 'approved')->count(),
            'approved_amount' => round((float) $refunds->where('status', 'approved')->sum('amount'), 2),
            'rejected_count' => $refunds->where('status', 'rejected')->count(),
            'rejected_amount' => round((float) $refunds->where('status', 'rejected')->sum('amount'), 2),
        ];

        $dailyTransactions = $verifiedPayments
            ->groupBy(fn (Payment $payment) => $payment->paid_at?->format('Y-m-d') ?? 'Unknown')
            ->map(fn ($group, $date) => ['date' => $date, 'count' => $group->count(), 'total' => round((float) $group->sum('amount'), 2)])
            ->sortKeysDesc()
            ->take(14)
            ->values();

        $monthlyTransactions = $verifiedPayments
            ->groupBy(fn (Payment $payment) => $payment->paid_at?->format('Y-m') ?? 'Unknown')
            ->map(fn ($group, $month) => ['month' => $month, 'count' => $group->count(), 'total' => round((float) $group->sum('amount'), 2)])
            ->sortKeysDesc()
            ->values();

        $annualTransactions = $verifiedPayments
            ->groupBy(fn (Payment $payment) => $payment->paid_at?->format('Y') ?? 'Unknown')
            ->map(fn ($group, $annualYear) => ['year' => $annualYear, 'count' => $group->count(), 'total' => round((float) $group->sum('amount'), 2)])
            ->sortKeysDesc()
            ->values();

        $receiptHistory = Payment::query()
            ->where('status', 'verified')
            ->when($year, fn ($q) => $q->whereHas('invoice', fn ($inner) => $inner->where('academic_year_id', $year->id)))
            ->with(['student', 'invoice'])
            ->latest('verified_at')
            ->latest('id')
            ->limit(10)
            ->get();

        $school = $this->currentSchool();
        $revenueShareEnabled = (bool) $school?->setting('revenue_share_enabled', false);
        $adminSharePercent = min(100.0, max(0.0, (float) $school?->setting('admin_revenue_percent', 0)));
        $instructorSharePercent = min(100.0 - $adminSharePercent, max(0.0, (float) $school?->setting('instructor_revenue_percent', 0)));
        $collected = (float) $invoices->sum('amount_paid');

        $revenueShares = [
            'enabled' => $revenueShareEnabled,
            'admin_percent' => $adminSharePercent,
            'instructor_percent' => $instructorSharePercent,
            'admin_amount' => $revenueShareEnabled ? round($collected * $adminSharePercent / 100, 2) : null,
            'instructor_amount' => $revenueShareEnabled ? round($collected * $instructorSharePercent / 100, 2) : null,
            'school_amount' => $revenueShareEnabled ? round(max(0.0, $collected - ($collected * $adminSharePercent / 100) - ($collected * $instructorSharePercent / 100)), 2) : null,
        ];

        return view('finance.reports', [
            'years' => $years,
            'year' => $year,
            'school' => $school,
            'totals' => [
                'billed' => (float) $invoices->sum('amount'),
                'collected' => $collected,
                'outstanding' => (float) $invoices->sum('balance'),
                'discounts' => $discountTotal,
                'scholarships' => $scholarshipTotal,
                'invoices' => $invoices->count(),
                'paid' => $invoices->where('status', 'paid')->count(),
                'partial' => $invoices->where('status', 'partial')->count(),
                'unpaid' => $invoices->where('status', 'unpaid')->count(),
            ],
            'byCategory' => $byCategory,
            'byGrade' => $byGrade,
            'methods' => $methods,
            'revenue' => $revenue,
            'refunds' => $refundSummary,
            'dailyTransactions' => $dailyTransactions,
            'monthlyTransactions' => $monthlyTransactions,
            'annualTransactions' => $annualTransactions,
            'receiptHistory' => $receiptHistory,
            'revenueShares' => $revenueShares,
            'exemptionsCount' => FeeExemption::query()
                ->where('is_active', true)
                ->when($year, fn ($q) => $q->where(fn ($inner) => $inner->whereNull('academic_year_id')->orWhere('academic_year_id', $year->id)))
                ->count(),
            'collectionRate' => (float) $invoices->sum('amount') > 0
                ? round((float) $invoices->sum('amount_paid') / (float) $invoices->sum('amount') * 100, 1)
                : null,
        ]);
    }
}
