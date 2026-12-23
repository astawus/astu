<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\FeeType;
use App\Models\FinanceAdjustment;
use App\Models\Invoice;
use App\Models\Refund;
use App\Models\Scholarship;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FinanceAdjustmentService
{
    private const MAX_AMOUNT = 100000000;

    /**
     * Generate an unguessable, school-scoped adjustment reference number.
     */
    public function nextReferenceNumber(string $schoolCode): string
    {
        do {
            $number = sprintf(
                'ADJ-%s-%s-%s',
                strtoupper($schoolCode),
                now()->format('Ym'),
                strtoupper(Str::random(5)),
            );
        } while (FinanceAdjustment::withoutGlobalScopes()->where('reference_number', $number)->exists());

        return $number;
    }

    /**
     * Record an explicit ledger adjustment without mutating payments or invoices.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(int $schoolId, array $data, User $recorder): FinanceAdjustment
    {
        return DB::transaction(function () use ($schoolId, $data, $recorder) {
            $source = (string) ($data['source'] ?? 'manual');
            $amount = round((float) $data['amount'], 2);
            $reason = trim((string) $data['reason']);

            if (! in_array($source, array_keys(FinanceAdjustment::SOURCES), true)) {
                throw ValidationException::withMessages(['source' => 'Choose a valid adjustment source.']);
            }

            if ($amount <= 0 || $amount > self::MAX_AMOUNT) {
                throw ValidationException::withMessages(['amount' => 'The adjustment amount must be greater than zero and within the allowed limit.']);
            }

            $school = School::query()->findOrFail($schoolId);

            $values = match ($source) {
                'refund' => $this->refundValues($schoolId, $data, $amount),
                'scholarship' => $this->scholarshipValues($schoolId, $data, $amount),
                default => $this->manualValues($schoolId, $data),
            };

            return FinanceAdjustment::withoutGlobalScopes()->create(array_merge($values, [
                'school_id' => $schoolId,
                'reference_number' => $this->nextReferenceNumber($school->code),
                'source' => $source,
                'amount' => $amount,
                'currency' => 'ETB',
                'reason' => $reason,
                'recorded_by' => $recorder->id,
                'recorded_at' => now(),
            ]));
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function refundValues(int $schoolId, array $data, float $amount): array
    {
        $refund = Refund::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->with(['payment.invoice'])
            ->lockForUpdate()
            ->find($data['refund_id'] ?? null);

        if (! $refund) {
            throw ValidationException::withMessages(['refund_id' => 'Choose an approved refund from this school.']);
        }

        if (! $refund->isApproved()) {
            throw ValidationException::withMessages(['refund_id' => 'Only approved refunds can be recorded as ledger adjustments.']);
        }

        if (FinanceAdjustment::withoutGlobalScopes()->where('refund_id', $refund->id)->exists()) {
            throw ValidationException::withMessages(['refund_id' => 'An adjustment record already exists for this refund.']);
        }

        if ($amount > (float) $refund->amount) {
            throw ValidationException::withMessages(['amount' => 'The adjustment cannot exceed the approved refund amount of '.number_format((float) $refund->amount, 2).' ETB.']);
        }

        $payment = $refund->payment;
        $invoice = $payment?->invoice;

        return [
            'student_id' => $payment?->student_id,
            'academic_year_id' => $invoice?->academic_year_id,
            'fee_type_id' => null,
            'invoice_id' => $payment?->invoice_id,
            'refund_id' => $refund->id,
            'scholarship_id' => null,
            'direction' => 'credit',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function scholarshipValues(int $schoolId, array $data, float $amount): array
    {
        $scholarship = Scholarship::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->lockForUpdate()
            ->find($data['scholarship_id'] ?? null);

        if (! $scholarship) {
            throw ValidationException::withMessages(['scholarship_id' => 'Choose an active scholarship from this school.']);
        }

        if (! $scholarship->is_active) {
            throw ValidationException::withMessages(['scholarship_id' => 'Only active scholarships can be recorded as ledger adjustments.']);
        }

        if (FinanceAdjustment::withoutGlobalScopes()->where('scholarship_id', $scholarship->id)->exists()) {
            throw ValidationException::withMessages(['scholarship_id' => 'An adjustment record already exists for this scholarship.']);
        }

        if ($scholarship->discount_amount !== null && $amount > (float) $scholarship->discount_amount) {
            throw ValidationException::withMessages(['amount' => 'The adjustment cannot exceed the scholarship fixed discount of '.number_format((float) $scholarship->discount_amount, 2).' ETB.']);
        }

        $invoice = null;

        if (! empty($data['invoice_id'])) {
            $invoice = Invoice::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->where('student_id', $scholarship->student_id)
                ->find($data['invoice_id']);

            if (! $invoice) {
                throw ValidationException::withMessages(['invoice_id' => 'The selected invoice must belong to the scholarship student in this school.']);
            }
        }

        return [
            'student_id' => $scholarship->student_id,
            'academic_year_id' => $scholarship->academic_year_id,
            'fee_type_id' => $scholarship->fee_type_id,
            'invoice_id' => $invoice?->id,
            'refund_id' => null,
            'scholarship_id' => $scholarship->id,
            'direction' => 'credit',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function manualValues(int $schoolId, array $data): array
    {
        $direction = (string) ($data['direction'] ?? '');

        if (! in_array($direction, array_keys(FinanceAdjustment::DIRECTIONS), true)) {
            throw ValidationException::withMessages(['direction' => 'Choose whether the manual adjustment is a credit or a debit.']);
        }

        if (empty($data['student_id'])) {
            throw ValidationException::withMessages(['student_id' => 'Choose a student for a manual adjustment.']);
        }

        $student = Student::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->find($data['student_id']);

        if (! $student) {
            throw ValidationException::withMessages(['student_id' => 'Choose a student from this school.']);
        }

        $academicYearId = $this->optionalSchoolRecord($schoolId, AcademicYear::class, $data['academic_year_id'] ?? null, 'academic_year_id', 'academic year');
        $feeTypeId = $this->optionalSchoolRecord($schoolId, FeeType::class, $data['fee_type_id'] ?? null, 'fee_type_id', 'fee type');
        $invoice = null;

        if (! empty($data['invoice_id'])) {
            $invoice = Invoice::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->where('student_id', $student->id)
                ->find($data['invoice_id']);

            if (! $invoice) {
                throw ValidationException::withMessages(['invoice_id' => 'The selected invoice must belong to the chosen student in this school.']);
            }
        }

        return [
            'student_id' => $student->id,
            'academic_year_id' => $academicYearId,
            'fee_type_id' => $feeTypeId,
            'invoice_id' => $invoice?->id,
            'refund_id' => null,
            'scholarship_id' => null,
            'direction' => $direction,
        ];
    }

    /**
     * @param  class-string<AcademicYear|FeeType>  $model
     */
    private function optionalSchoolRecord(int $schoolId, string $model, mixed $id, string $field, string $label): ?int
    {
        if (empty($id)) {
            return null;
        }

        $exists = $model::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->whereKey($id)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([$field => "Choose a {$label} from this school."]);
        }

        return (int) $id;
    }
}
