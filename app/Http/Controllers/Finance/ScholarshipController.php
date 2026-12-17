<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\FeeType;
use App\Models\Scholarship;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ScholarshipController extends Controller
{
    public function index(Request $request): View
    {
        $schoolId = $this->schoolId();

        $query = Scholarship::query()->with(['student', 'feeType', 'academicYear', 'approver']);

        if ($status = $request->string('status')->toString()) {
            $query->where('is_active', $status === 'active');
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($student) => $student
                        ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('student_number', 'like', "%{$search}%"));
            });
        }

        $base = Scholarship::query();

        return view('finance.scholarships.index', [
            'scholarships' => $query->latest()->paginate(20)->withQueryString(),
            'students' => Student::query()->where('status', 'active')->orderBy('first_name')->get(),
            'feeTypes' => FeeType::query()->orderBy('name')->get(),
            'years' => AcademicYear::query()->orderByDesc('start_date')->get(),
            'stats' => [
                'total' => (clone $base)->count(),
                'active' => (clone $base)->where('is_active', true)->count(),
                'inactive' => (clone $base)->where('is_active', false)->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $this->schoolId();

        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            'name' => ['required', 'string', 'max:150'],
            'fee_type_id' => ['nullable', Rule::exists('fee_types', 'id')->where('school_id', $schoolId)],
            'academic_year_id' => ['nullable', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'discount_type' => ['required', Rule::in(['percent', 'amount'])],
            'discount_value' => ['required', 'numeric', 'min:0.01', 'max:10000000'],
        ]);

        if ($data['discount_type'] === 'percent' && (float) $data['discount_value'] > 100) {
            throw ValidationException::withMessages([
                'discount_value' => 'A percentage discount cannot exceed 100%.',
            ]);
        }

        $student = Student::query()->findOrFail($data['student_id']);

        $scholarship = Scholarship::query()->create([
            'school_id' => $schoolId,
            'student_id' => $student->id,
            'fee_type_id' => $data['fee_type_id'] ?? null,
            'name' => $data['name'],
            'discount_percent' => $data['discount_type'] === 'percent' ? $data['discount_value'] : null,
            'discount_amount' => $data['discount_type'] === 'amount' ? $data['discount_value'] : null,
            'academic_year_id' => $data['academic_year_id'] ?? null,
            'is_active' => true,
            'approved_by' => $request->user()->id,
        ]);

        $this->audit('finance.scholarship_recorded', $scholarship, "Scholarship {$scholarship->name} recorded for {$student->fullName()}");

        return back()->with('success', 'Scholarship recorded as an administrative record. Invoices are not adjusted automatically.');
    }

    public function toggle(Request $request, Scholarship $scholarship): RedirectResponse
    {
        $this->ensureTenant($scholarship);

        $scholarship->update(['is_active' => ! $scholarship->is_active]);

        $status = $scholarship->is_active ? 'active' : 'inactive';
        $this->audit('finance.scholarship_status_changed', $scholarship, "Scholarship {$scholarship->name} set to {$status}");

        return back()->with('success', "Scholarship marked {$status}.");
    }

    public function destroy(Scholarship $scholarship): RedirectResponse
    {
        $this->ensureTenant($scholarship);

        $name = $scholarship->name;
        $scholarship->delete();

        $this->audit('finance.scholarship_deleted', null, "Scholarship {$name} deleted");

        return back()->with('success', "Scholarship {$name} removed.");
    }
}
