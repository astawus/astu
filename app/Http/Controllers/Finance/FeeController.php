<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FeeController extends Controller
{
    public const CATEGORIES = ['tuition', 'registration', 'examination', 'transport', 'boarding', 'uniform', 'library', 'lms', 'other'];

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
            ],
        ]);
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

        return view('finance.reports', [
            'years' => $years,
            'year' => $year,
            'totals' => [
                'billed' => (float) $invoices->sum('amount'),
                'collected' => (float) $invoices->sum('amount_paid'),
                'outstanding' => (float) $invoices->sum('balance'),
                'invoices' => $invoices->count(),
                'paid' => $invoices->where('status', 'paid')->count(),
                'partial' => $invoices->where('status', 'partial')->count(),
                'unpaid' => $invoices->where('status', 'unpaid')->count(),
            ],
            'byCategory' => $byCategory,
            'byGrade' => $byGrade,
            'methods' => $methods,
            'collectionRate' => (float) $invoices->sum('amount') > 0
                ? round((float) $invoices->sum('amount_paid') / (float) $invoices->sum('amount') * 100, 1)
                : null,
        ]);
    }
}
