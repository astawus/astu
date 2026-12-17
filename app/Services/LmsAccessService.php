<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Invoice;
use App\Models\School;
use App\Models\Student;
use Illuminate\Support\Str;

class LmsAccessService
{
    public function feeAmount(School $school): float
    {
        return (float) $school->setting('lms_access_fee', 500);
    }

    public function feeRequired(School $school): bool
    {
        return (bool) $school->setting('lms_fee_required_for_paid_courses', true);
    }

    /**
     * Find the student's LMS access fee invoice for the current academic year.
     */
    public function currentFeeInvoice(Student $student): ?Invoice
    {
        $yearId = AcademicYear::withoutGlobalScopes()
            ->where('school_id', $student->school_id)
            ->where('is_current', true)
            ->value('id');

        return Invoice::withoutGlobalScopes()
            ->where('school_id', $student->school_id)
            ->where('student_id', $student->id)
            ->where('category', 'lms')
            ->when($yearId, fn ($q) => $q->where(fn ($inner) => $inner->where('academic_year_id', $yearId)->orWhereNull('academic_year_id')))
            ->latest('id')
            ->first();
    }

    public function hasPaidFee(Student $student): bool
    {
        $invoice = $this->currentFeeInvoice($student);

        return $invoice !== null && $invoice->status === 'paid';
    }

    /**
     * Create (or return) the LMS access fee invoice for a student.
     */
    public function ensureFeeInvoice(Student $student): Invoice
    {
        $existing = $this->currentFeeInvoice($student);

        if ($existing) {
            return $existing;
        }

        $school = School::query()->findOrFail($student->school_id);
        $year = AcademicYear::withoutGlobalScopes()
            ->where('school_id', $student->school_id)
            ->where('is_current', true)
            ->first();

        $amount = $this->feeAmount($school);

        return Invoice::withoutGlobalScopes()->create([
            'school_id' => $student->school_id,
            'student_id' => $student->id,
            'academic_year_id' => $year?->id,
            'category' => 'lms',
            'invoice_number' => $this->nextInvoiceNumber($school->code, 'LMS'),
            'description' => 'LMS access fee — '.($year?->name ?? now()->year),
            'amount' => $amount,
            'amount_paid' => 0,
            'balance' => $amount,
            'currency' => 'ETB',
            'due_date' => now()->addDays(14)->toDateString(),
            'period_start' => $year?->start_date?->toDateString() ?? now()->startOfYear()->toDateString(),
            'period_end' => $year?->end_date?->toDateString() ?? now()->endOfYear()->toDateString(),
            'status' => 'unpaid',
            'issued_by' => auth()->id(),
        ]);
    }

    /**
     * Whether a student may enrol in a given course.
     *
     * Free courses need no payment. Paid courses require the school's LMS access
     * fee invoice to be fully paid (verified payments only).
     */
    public function canEnrol(Student $student, Course $course): bool
    {
        if ($course->is_free || (float) $course->price <= 0) {
            return true;
        }

        $school = School::withoutGlobalScopes()->find($student->school_id);

        if ($school && ! $this->feeRequired($school)) {
            return true;
        }

        return $this->hasPaidFee($student);
    }

    public function enrol(Student $student, Course $course, ?int $enrolledBy = null): CourseEnrollment
    {
        return CourseEnrollment::withoutGlobalScopes()->firstOrCreate(
            ['course_id' => $course->id, 'student_id' => $student->id],
            [
                'school_id' => $course->school_id,
                'status' => 'active',
                'enrolled_by' => $enrolledBy,
                'enrolled_at' => now(),
            ],
        );
    }

    public function nextInvoiceNumber(string $schoolCode, string $prefix = 'INV'): string
    {
        do {
            $number = sprintf('%s-%s-%s-%s', strtoupper($prefix), strtoupper($schoolCode), now()->format('Ym'), strtoupper(Str::random(4)));
        } while (Invoice::withoutGlobalScopes()->where('invoice_number', $number)->exists());

        return $number;
    }
}
