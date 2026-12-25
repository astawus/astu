<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\FeeExemption;
use App\Models\Invoice;
use App\Models\Scholarship;
use App\Models\School;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LmsAccessService
{
    /**
     * @var list<string>
     */
    public const BILLING_PERIODS = ['one_time', 'monthly', 'per_semester', 'annual', 'other'];

    /**
     * Normalise supported billing period aliases to a canonical value.
     */
    public function normalizeBillingPeriod(?string $period): string
    {
        $value = strtolower(trim((string) $period));

        return match ($value) {
            'one-time', 'one_time', 'once', 'single' => 'one_time',
            'monthly', 'month' => 'monthly',
            'per_semester', 'semester', 'termly', 'term', 'per-term' => 'per_semester',
            'annual', 'yearly', 'academic_year', 'per_academic_year', 'year' => 'annual',
            default => in_array($value, self::BILLING_PERIODS, true) ? $value : 'annual',
        };
    }

    public function feeAmount(School $school): float
    {
        return max(0.0, (float) $school->setting('lms_access_fee', 500));
    }

    public function billingPeriod(School $school): string
    {
        return $this->normalizeBillingPeriod((string) $school->setting('lms_billing_period', 'annual'));
    }

    public function effectiveDate(School $school): ?Carbon
    {
        $value = $school->setting('lms_effective_date');

        return filled($value) ? Carbon::parse($value)->startOfDay() : null;
    }

    public function gracePeriodDays(School $school): int
    {
        return max(0, (int) $school->setting('lms_grace_period_days', 0));
    }

    public function validityDays(School $school): ?int
    {
        $days = (int) $school->setting('lms_validity_days', 0);

        return $days > 0 ? $days : null;
    }

    public function renewalEnabled(School $school): bool
    {
        return (bool) $school->setting('lms_renewal_enabled', true);
    }

    public function suspensionRule(School $school): string
    {
        return (string) $school->setting('lms_suspension_rule', 'suspend_after_grace');
    }

    public function refundPolicy(School $school): string
    {
        return (string) $school->setting('lms_refund_policy', 'administrative_review');
    }

    public function dueDays(School $school): int
    {
        return max(0, (int) $school->setting('lms_due_days', 14));
    }

    public function discountPercent(School $school): float
    {
        return min(100.0, max(0.0, (float) $school->setting('lms_discount_percent', 0)));
    }

    /**
     * Human-readable summary of the configured LMS access fee policy.
     *
     * @return array<string, mixed>
     */
    public function policy(School $school): array
    {
        return [
            'amount' => $this->feeAmount($school),
            'billing_period' => $this->billingPeriod($school),
            'effective_date' => $this->effectiveDate($school)?->toDateString(),
            'due_date' => filled($school->setting('lms_due_date')) ? Carbon::parse((string) $school->setting('lms_due_date'))->toDateString() : null,
            'due_days' => $this->dueDays($school),
            'grace_period_days' => $this->gracePeriodDays($school),
            'validity_days' => $this->validityDays($school),
            'renewal_enabled' => $this->renewalEnabled($school),
            'suspension_rule' => $this->suspensionRule($school),
            'refund_policy' => $this->refundPolicy($school),
            'fee_required' => $this->feeRequired($school),
            'discount_percent' => $this->discountPercent($school),
            'compulsory_materials_exempt' => $this->compulsoryMaterialsExempt($school),
        ];
    }

    /**
     * Compulsory school-provided materials are never blocked by an optional LMS fee.
     */
    public function compulsoryMaterialsExempt(School $school): bool
    {
        return (bool) $school->setting('lms_compulsory_materials_exempt', true);
    }

    public function feeRequired(School $school): bool
    {
        if (! (bool) $school->setting('lms_access_enabled', true)) {
            return false;
        }

        if (! $school->isActive()) {
            return false;
        }

        $effective = $this->effectiveDate($school);

        if ($effective !== null && now()->startOfDay()->lt($effective)) {
            return false;
        }

        return (bool) $school->setting('lms_fee_required_for_paid_courses', true);
    }

    protected function activeAcademicYear(Student $student): ?AcademicYear
    {
        return AcademicYear::withoutGlobalScopes()
            ->where('school_id', $student->school_id)
            ->where('is_current', true)
            ->first();
    }

    /**
     * Find the student's latest LMS access fee invoice for the current academic year.
     */
    public function currentFeeInvoice(Student $student): ?Invoice
    {
        $yearId = $this->activeAcademicYear($student)?->id;

        return Invoice::withoutGlobalScopes()
            ->where('school_id', $student->school_id)
            ->where('student_id', $student->id)
            ->where('category', 'lms')
            ->when($yearId, fn ($q) => $q->where(fn ($inner) => $inner->where('academic_year_id', $yearId)->orWhereNull('academic_year_id')))
            ->latest('id')
            ->first();
    }

    public function latestCourseInvoice(Student $student, Course $course): ?Invoice
    {
        $yearId = $this->activeAcademicYear($student)?->id;

        return Invoice::withoutGlobalScopes()
            ->where('school_id', $student->school_id)
            ->where('student_id', $student->id)
            ->where('category', 'optional_course')
            ->where('course_id', $course->id)
            ->when($yearId, fn ($q) => $q->where(fn ($inner) => $inner->where('academic_year_id', $yearId)->orWhereNull('academic_year_id')))
            ->latest('id')
            ->first();
    }

    public function activeExemption(Student $student, string $category, ?AcademicYear $year = null): ?FeeExemption
    {
        $today = now()->startOfDay();
        $year ??= $this->activeAcademicYear($student);

        return FeeExemption::withoutGlobalScopes()
            ->where('school_id', $student->school_id)
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->whereIn('fee_category', ['all', $category])
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $today))
            ->when($year, fn ($q) => $q->where(fn ($inner) => $inner->whereNull('academic_year_id')->orWhere('academic_year_id', $year->id)))
            ->orderByDesc('id')
            ->first();
    }

    public function hasActiveExemption(Student $student, string $category = 'lms_access'): bool
    {
        return $this->activeExemption($student, $category) !== null;
    }

    /**
     * Calculate configured discount and scholarship deductions without mutating existing invoices.
     *
     * @return array{base: float, discount: float, scholarship: float, payable: float}
     */
    public function feeBreakdown(Student $student, School $school, float $base, string $feeCategory, ?Course $course = null): array
    {
        $base = max(0.0, round($base, 2));
        $discount = round($base * min(100, max(0, (float) $school->setting('lms_discount_percent', 0))) / 100, 2);
        $scholarshipTotal = 0.0;
        $yearId = $this->activeAcademicYear($student)?->id;

        $scholarships = Scholarship::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->when($yearId, fn ($q) => $q->where(fn ($inner) => $inner->whereNull('academic_year_id')->orWhere('academic_year_id', $yearId)))
            ->with('feeType')
            ->get();

        foreach ($scholarships as $scholarship) {
            if ($scholarship->fee_type_id !== null) {
                $type = $scholarship->feeType;
                $typeCategory = strtolower((string) $type?->category);
                $matches = in_array($typeCategory, [$feeCategory, 'lms', 'lms_access', 'optional_course'], true);

                if (! $matches) {
                    continue;
                }
            }

            if ($scholarship->discount_percent !== null) {
                $scholarshipTotal += $base * (float) $scholarship->discount_percent / 100;
            } elseif ($scholarship->discount_amount !== null) {
                $scholarshipTotal += (float) $scholarship->discount_amount;
            }
        }

        $scholarship = round(min($base, max(0.0, $scholarshipTotal)), 2);
        $payable = round(max(0.0, $base - $discount - $scholarship), 2);

        return ['base' => $base, 'discount' => $discount, 'scholarship' => $scholarship, 'payable' => $payable];
    }

    /**
     * @return array{start: Carbon, end: Carbon, period: string}
     */
    protected function periodWindow(School $school, ?AcademicYear $year, ?Carbon $from = null, ?string $periodOverride = null): array
    {
        $period = $periodOverride !== null
            ? $this->normalizeBillingPeriod($periodOverride)
            : $this->billingPeriod($school);

        $today = now()->startOfDay();
        $yearStart = $year?->start_date?->copy()->startOfDay();
        $yearEnd = $year?->end_date?->copy()->startOfDay();
        $configuredStart = $from?->copy()->startOfDay() ?? $this->effectiveDate($school);

        if ($configuredStart !== null) {
            $start = $configuredStart;
        } elseif ($yearStart !== null && $yearEnd !== null && $yearEnd->gte($today)) {
            $start = $yearStart;
        } else {
            $start = $today;
        }

        // Roll a past-anchored recurring cycle forward so a fee purchased mid-cycle
        // starts in the current month/semester instead of expiring before payment.
        if ($from === null && in_array($period, ['monthly', 'per_semester'], true)) {
            $step = $period === 'monthly' ? 1 : 6;

            while ($start->copy()->addMonthsNoOverflow($step)->subDay()->lt($today)) {
                $start = $start->copy()->addMonthsNoOverflow($step);
            }
        }

        $activeYearEnd = $yearEnd !== null && $yearEnd->gte($start) ? $yearEnd : null;
        $end = match ($period) {
            'monthly' => $start->copy()->addMonthNoOverflow()->subDay(),
            'per_semester' => $start->copy()->addMonthsNoOverflow(6)->subDay(),
            'annual' => $from === null && $activeYearEnd !== null
                ? $activeYearEnd
                : $start->copy()->addYearNoOverflow()->subDay(),
            'one_time' => $activeYearEnd
                ? $activeYearEnd
                : $start->copy()->addYearsNoOverflow(10)->subDay(),
            default => $activeYearEnd
                ? $activeYearEnd
                : $start->copy()->addMonthNoOverflow()->subDay(),
        };

        if ($period === 'one_time' && $from !== null) {
            $end = $start->copy()->addYearsNoOverflow(10)->subDay();
        }

        $validityDays = $this->validityDays($school);

        if ($validityDays !== null) {
            $end = $start->copy()->addDays($validityDays - 1);
        }

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        return ['start' => $start, 'end' => $end, 'period' => $period];
    }

    protected function dueDateFor(School $school, Carbon $issuedAt, ?AcademicYear $year = null): Carbon
    {
        $configured = $school->setting('lms_due_date');

        if (filled($configured)) {
            return Carbon::parse($configured)->startOfDay();
        }

        return $issuedAt->copy()->addDays($this->dueDays($school))->startOfDay();
    }

    protected function effectiveGraceDays(School $school): int
    {
        return $this->suspensionRule($school) === 'immediate' ? 0 : $this->gracePeriodDays($school);
    }

    protected function graceUntil(Invoice $invoice, School $school): ?Carbon
    {
        if ($invoice->period_end === null) {
            return null;
        }

        return $invoice->period_end->copy()->addDays($this->effectiveGraceDays($school));
    }

    /**
     * Evaluate a paid invoice's validity window, including configured grace.
     *
     * @return array{valid: bool, state: string, reason: string, grace_until: ?Carbon, renewal_required: bool}
     */
    public function invoiceValidity(Invoice $invoice, School $school): array
    {
        if ($invoice->status !== 'paid') {
            return [
                'valid' => false,
                'state' => 'pending_payment',
                'reason' => 'The invoice has not been fully paid with verified payments.',
                'grace_until' => null,
                'renewal_required' => false,
            ];
        }

        $today = now()->startOfDay();

        if ($invoice->period_start !== null && $today->lt($invoice->period_start->copy()->startOfDay())) {
            return [
                'valid' => false,
                'state' => 'scheduled',
                'reason' => 'Paid access begins on '.$invoice->period_start->toDateString().'.',
                'grace_until' => null,
                'renewal_required' => false,
            ];
        }

        if ($invoice->period_end === null) {
            return [
                'valid' => true,
                'state' => 'active',
                'reason' => 'Access is active.',
                'grace_until' => null,
                'renewal_required' => false,
            ];
        }

        $graceUntil = $this->graceUntil($invoice, $school);

        if ($today->lte($invoice->period_end->copy()->startOfDay())) {
            return [
                'valid' => true,
                'state' => 'active',
                'reason' => 'Access is active through '.$invoice->period_end->toDateString().'.',
                'grace_until' => $graceUntil,
                'renewal_required' => false,
            ];
        }

        if ($graceUntil !== null && $today->lte($graceUntil)) {
            return [
                'valid' => true,
                'state' => 'grace_period',
                'reason' => 'Access is in the grace period until '.$graceUntil->toDateString().'; renewal is due.',
                'grace_until' => $graceUntil,
                'renewal_required' => true,
            ];
        }

        return [
            'valid' => false,
            'state' => 'expired',
            'reason' => 'The paid access period ended on '.$invoice->period_end->toDateString().'.',
            'grace_until' => $graceUntil,
            'renewal_required' => true,
        ];
    }

    /**
     * @return array{eligible: bool, state: string, reason: string, invoice: ?Invoice, valid_until: ?string, grace_until: ?string, renewal_required: bool, exempt: bool, fee_required: bool}
     */
    public function feeStatus(Student $student, ?School $school = null): array
    {
        $school ??= School::withoutGlobalScopes()->find($student->school_id);

        if ($student->status !== 'active' || $student->trashed()) {
            return $this->statusPayload(false, 'account_inactive', 'Student account is not active.', null, false, false);
        }

        if (! $school || ! $school->isActive()) {
            return $this->statusPayload(false, 'school_unauthorized', 'School is not active or authorized.', null, false, false);
        }

        $year = $this->activeAcademicYear($student);

        if ($this->activeExemption($student, 'lms_access', $year)) {
            return $this->statusPayload(true, 'exempt', 'Institutionally exempt from the LMS access fee.', null, true, (bool) $school->setting('lms_fee_required_for_paid_courses', true));
        }

        if (! $this->feeRequired($school)) {
            return $this->statusPayload(true, 'not_required', 'LMS access fee is not required under current billing policy.', null, false, false);
        }

        $invoice = $this->currentFeeInvoice($student);

        if (! $invoice) {
            return $this->statusPayload(false, 'payment_required', 'LMS access fee payment is required.', null, false, true);
        }

        $validity = $this->invoiceValidity($invoice, $school);

        if ($validity['valid']) {
            return $this->statusPayload(
                true,
                $validity['state'],
                $validity['reason'],
                $invoice,
                false,
                true,
                $invoice->period_end?->toDateString(),
                $validity['grace_until']?->toDateString(),
                $validity['renewal_required'],
            );
        }

        if ($invoice->status === 'paid') {
            return $this->statusPayload(
                false,
                $validity['state'],
                $validity['reason'],
                $invoice,
                false,
                true,
                $invoice->period_end?->toDateString(),
                $validity['grace_until']?->toDateString(),
                true,
            );
        }

        $graceUntil = $invoice->due_date
            ? $invoice->due_date->copy()->startOfDay()->addDays($this->effectiveGraceDays($school))
            : null;

        if ($graceUntil !== null && now()->startOfDay()->gt($graceUntil)) {
            if ($this->suspensionRule($school) === 'none') {
                return $this->statusPayload(
                    true,
                    'overdue',
                    'The LMS access fee is overdue, but suspension is disabled under current policy.',
                    $invoice,
                    false,
                    true,
                    null,
                    $graceUntil->toDateString(),
                    true,
                );
            }

            return $this->statusPayload(
                false,
                'suspended',
                'LMS access fee is overdue beyond the grace period; paid access is suspended.',
                $invoice,
                false,
                true,
                null,
                $graceUntil->toDateString(),
                false,
            );
        }

        return $this->statusPayload(
            false,
            'pending_payment',
            'The LMS access fee invoice is awaiting verified payment.',
            $invoice,
            false,
            true,
            null,
            $graceUntil?->toDateString(),
            false,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function statusPayload(
        bool $eligible,
        string $state,
        string $reason,
        ?Invoice $invoice,
        bool $exempt,
        bool $feeRequired,
        ?string $validUntil = null,
        ?string $graceUntil = null,
        bool $renewalRequired = false,
    ): array {
        return [
            'eligible' => $eligible,
            'state' => $state,
            'reason' => $reason,
            'invoice' => $invoice,
            'fee_required' => $feeRequired,
            'exempt' => $exempt,
            'valid_until' => $validUntil,
            'grace_until' => $graceUntil,
            'renewal_required' => $renewalRequired,
        ];
    }

    public function hasPaidFee(Student $student): bool
    {
        return (bool) $this->feeStatus($student)['eligible'];
    }

    /**
     * @return array{start: Carbon, end: Carbon, period: string}
     */
    public function previewPeriod(Student $student, ?string $period = null): array
    {
        $school = School::withoutGlobalScopes()->findOrFail($student->school_id);
        $year = $this->activeAcademicYear($student);

        return $this->periodWindow($school, $year, null, $period);
    }

    /**
     * Create (or return) the LMS access fee invoice for a student, including renewals when due.
     */
    public function ensureFeeInvoice(Student $student): Invoice
    {
        $school = School::withoutGlobalScopes()->findOrFail($student->school_id);
        $year = $this->activeAcademicYear($student);
        $existing = $this->currentFeeInvoice($student);
        $renewal = false;
        $from = null;

        if ($existing) {
            if ($existing->status !== 'paid') {
                return $existing;
            }

            $validity = $this->invoiceValidity($existing, $school);

            if ($validity['valid']) {
                return $existing;
            }

            if (! $this->renewalEnabled($school)) {
                return $existing;
            }

            $nextStart = $existing->period_end?->copy()->addDay()->startOfDay() ?? now()->startOfDay();

            if ($nextStart->lt(now()->startOfDay())) {
                $nextStart = now()->startOfDay();
            }

            $from = $nextStart;
            $renewal = true;
        }

        return DB::transaction(function () use ($student, $school, $year, $from, $renewal) {
            $latest = $this->currentFeeInvoice($student);

            if ($latest && $latest->status !== 'paid') {
                return $latest;
            }

            if ($latest && $latest->status === 'paid' && $this->invoiceValidity($latest, $school)['valid']) {
                return $latest;
            }

            $window = $this->periodWindow($school, $year, $from);
            $issuedAt = now()->startOfDay();
            $breakdown = $this->feeBreakdown($student, $school, $this->feeAmount($school), 'lms_access');
            $amount = $breakdown['payable'];
            $prefix = 'LMS';

            return Invoice::withoutGlobalScopes()->create([
                'school_id' => $student->school_id,
                'student_id' => $student->id,
                'academic_year_id' => $year?->id,
                'category' => 'lms',
                'fee_category' => 'lms_access',
                'billing_period' => $window['period'],
                'invoice_number' => $this->nextInvoiceNumber($school->code, $prefix),
                'description' => ($renewal ? 'LMS access fee renewal — ' : 'LMS access fee — ').($year?->name ?? $window['start']->format('Y')),
                'amount' => $amount,
                'discount_amount' => $breakdown['discount'],
                'scholarship_amount' => $breakdown['scholarship'],
                'amount_paid' => 0,
                'balance' => $amount,
                'currency' => 'ETB',
                'due_date' => $this->dueDateFor($school, $issuedAt, $year)->toDateString(),
                'period_start' => $window['start']->toDateString(),
                'period_end' => $window['end']->toDateString(),
                'status' => $amount <= 0 ? 'paid' : 'unpaid',
                'issued_by' => auth()->id(),
            ]);
        });
    }

    /**
     * Create or return an independently priced optional/supplementary/public course invoice.
     */
    public function ensureOptionalCourseInvoice(Student $student, Course $course): Invoice
    {
        $school = School::withoutGlobalScopes()->findOrFail($student->school_id);
        $year = $this->activeAcademicYear($student);
        $existing = $this->latestCourseInvoice($student, $course);
        $renewal = false;
        $from = null;

        if ($existing) {
            if ($existing->status !== 'paid' || $this->invoiceValidity($existing, $school)['valid']) {
                return $existing;
            }

            if (! $this->renewalEnabled($school)) {
                return $existing;
            }

            $nextStart = $existing->period_end?->copy()->addDay()->startOfDay() ?? now()->startOfDay();

            if ($nextStart->lt(now()->startOfDay())) {
                $nextStart = now()->startOfDay();
            }

            $from = $nextStart;
            $renewal = true;
        }

        return DB::transaction(function () use ($student, $school, $year, $course, $from, $renewal) {
            $latest = $this->latestCourseInvoice($student, $course);

            if ($latest && ($latest->status !== 'paid' || $this->invoiceValidity($latest, $school)['valid'])) {
                return $latest;
            }

            $periodOverride = $school->setting('optional_course_billing_period');
            $window = $this->periodWindow($school, $year, $from, filled($periodOverride) ? (string) $periodOverride : 'one_time');
            $base = max(0.0, (float) $course->price);
            $breakdown = $this->feeBreakdown($student, $school, $base, 'optional_course', $course);
            $amount = $breakdown['payable'];

            return Invoice::withoutGlobalScopes()->create([
                'school_id' => $course->school_id,
                'student_id' => $student->id,
                'academic_year_id' => $year?->id,
                'course_id' => $course->id,
                'category' => 'optional_course',
                'fee_category' => 'optional_course',
                'billing_period' => $window['period'],
                'invoice_number' => $this->nextInvoiceNumber($school->code, 'CRS'),
                'description' => ($renewal ? 'Optional course renewal — ' : 'Optional course — ').$course->title,
                'amount' => $amount,
                'discount_amount' => $breakdown['discount'],
                'scholarship_amount' => $breakdown['scholarship'],
                'amount_paid' => 0,
                'balance' => $amount,
                'currency' => $course->currency ?: 'ETB',
                'due_date' => $this->dueDateFor($school, now()->startOfDay(), $year)->toDateString(),
                'period_start' => $window['start']->toDateString(),
                'period_end' => $window['end']->toDateString(),
                'status' => $amount <= 0 ? 'paid' : 'unpaid',
                'issued_by' => auth()->id(),
            ]);
        });
    }

    public function ensureInvoiceForCourse(Student $student, Course $course): Invoice
    {
        if ($course->usesOptionalCoursePricing()) {
            return $this->ensureOptionalCourseInvoice($student, $course);
        }

        return $this->ensureFeeInvoice($student);
    }

    /**
     * Whether a student's account and school authorise LMS participation.
     *
     * @return array{eligible: bool, reason: ?string}
     */
    public function accountStatus(Student $student, ?School $school = null): array
    {
        $school ??= School::withoutGlobalScopes()->find($student->school_id);

        if ($student->status !== 'active' || $student->trashed()) {
            return ['eligible' => false, 'reason' => 'Student account is not active.'];
        }

        if (! $school || ! $school->isActive()) {
            return ['eligible' => false, 'reason' => 'School is not active or authorised.'];
        }

        return ['eligible' => true, 'reason' => null];
    }

    protected function courseEligible(Student $student, Course $course): array
    {
        $account = $this->accountStatus($student);

        if (! $account['eligible']) {
            return $account;
        }

        if ((int) $student->school_id !== (int) $course->school_id) {
            return ['eligible' => false, 'reason' => 'Course belongs to another school.'];
        }

        if ($course->status !== 'published') {
            return ['eligible' => false, 'reason' => 'Course is not published.'];
        }

        if ($course->grade_level_id !== null) {
            $enrollment = $student->activeEnrollment()->with('gradeLevel')->first();

            if (! $enrollment || (int) $enrollment->grade_level_id !== (int) $course->grade_level_id) {
                return ['eligible' => false, 'reason' => 'Course is not available for the student\'s grade level.'];
            }
        }

        return ['eligible' => true, 'reason' => null];
    }

    public function compulsoryMaterialsAreIncluded(Student $student, Course $course): bool
    {
        $school = School::withoutGlobalScopes()->find($student->school_id);

        return $course->course_type === 'compulsory'
            && $school !== null
            && $this->compulsoryMaterialsExempt($school);
    }

    /**
     * Whether a student may enrol in a given course.
     */
    public function canEnrol(Student $student, Course $course): bool
    {
        return $this->enrolmentDecision($student, $course)['allowed'];
    }

    /**
     * @return array{allowed: bool, reason: string, invoice: ?Invoice, billing_mode: string, payment_required: bool}
     */
    public function enrolmentDecision(Student $student, Course $course): array
    {
        $eligible = $this->courseEligible($student, $course);

        if (! $eligible['eligible']) {
            return [
                'allowed' => false,
                'reason' => $eligible['reason'] ?? 'Course is not eligible.',
                'invoice' => null,
                'billing_mode' => $this->billingMode($course),
                'payment_required' => false,
            ];
        }

        $mode = $this->billingMode($course);

        if ($mode === 'free' || $mode === 'compulsory') {
            return [
                'allowed' => true,
                'reason' => 'Course is available without an optional LMS payment.',
                'invoice' => null,
                'billing_mode' => $mode,
                'payment_required' => false,
            ];
        }

        $school = School::withoutGlobalScopes()->findOrFail($student->school_id);

        if ($mode === 'optional_course') {
            $year = $this->activeAcademicYear($student);
            $exempt = $this->activeExemption($student, 'optional_course', $year);

            if ($exempt) {
                return [
                    'allowed' => true,
                    'reason' => 'Exempt from optional course fee.',
                    'invoice' => null,
                    'billing_mode' => $mode,
                    'payment_required' => false,
                ];
            }

            $invoice = $this->latestCourseInvoice($student, $course);

            if ($invoice && $this->invoiceValidity($invoice, $school)['valid']) {
                return [
                    'allowed' => true,
                    'reason' => 'Optional course payment is verified and valid.',
                    'invoice' => $invoice,
                    'billing_mode' => $mode,
                    'payment_required' => false,
                ];
            }

            return [
                'allowed' => false,
                'reason' => $invoice
                    ? $this->invoiceValidity($invoice, $school)['reason']
                    : 'Optional course payment is required before enrolment.',
                'invoice' => $invoice,
                'billing_mode' => $mode,
                'payment_required' => true,
            ];
        }

        if (! $this->feeRequired($school)) {
            return [
                'allowed' => true,
                'reason' => 'LMS access fee is not required under current policy.',
                'invoice' => null,
                'billing_mode' => $mode,
                'payment_required' => false,
            ];
        }

        $status = $this->feeStatus($student, $school);

        if ($status['eligible']) {
            return [
                'allowed' => true,
                'reason' => $status['reason'],
                'invoice' => $status['invoice'],
                'billing_mode' => $mode,
                'payment_required' => false,
            ];
        }

        return [
            'allowed' => false,
            'reason' => $status['reason'],
            'invoice' => $status['invoice'],
            'billing_mode' => $mode,
            'payment_required' => true,
        ];
    }

    public function billingMode(Course $course): string
    {
        if ($course->is_free || (float) $course->price <= 0) {
            return 'free';
        }

        if ($course->course_type === 'compulsory') {
            return 'compulsory';
        }

        if ($course->usesOptionalCoursePricing()) {
            return 'optional_course';
        }

        return 'lms_access';
    }

    /**
     * Whether an actively enrolled student may access course content and assessments.
     */
    public function canAccessCourse(Student $student, Course $course, ?CourseEnrollment $enrollment = null): bool
    {
        return $this->accessDecision($student, $course, $enrollment)['allowed'];
    }

    /**
     * @return array{allowed: bool, reason: string, billing_mode: string, access_state: string, invoice: ?Invoice}
     */
    public function accessDecision(Student $student, Course $course, ?CourseEnrollment $enrollment = null): array
    {
        $eligible = $this->courseEligible($student, $course);

        if (! $eligible['eligible']) {
            return ['allowed' => false, 'reason' => $eligible['reason'] ?? 'Course is not eligible.', 'billing_mode' => $this->billingMode($course), 'access_state' => 'account_inactive', 'invoice' => null];
        }

        $enrollment ??= CourseEnrollment::query()
            ->where('course_id', $course->id)
            ->where('student_id', $student->id)
            ->first();

        if (! $enrollment || $enrollment->status !== 'active') {
            return ['allowed' => false, 'reason' => 'An active course enrolment is required.', 'billing_mode' => $this->billingMode($course), 'access_state' => 'not_enrolled', 'invoice' => null];
        }

        $mode = $this->billingMode($course);

        if ($mode === 'free' || $mode === 'compulsory') {
            return [
                'allowed' => true,
                'reason' => $mode === 'compulsory'
                    ? 'Compulsory school-provided materials remain accessible regardless of optional LMS fee status.'
                    : 'Free course access is active.',
                'billing_mode' => $mode,
                'access_state' => 'active',
                'invoice' => null,
            ];
        }

        $school = School::withoutGlobalScopes()->findOrFail($student->school_id);

        if ($mode === 'optional_course') {
            $exempt = $this->activeExemption($student, 'optional_course');

            if ($exempt) {
                return ['allowed' => true, 'reason' => 'Exempt from optional course fee.', 'billing_mode' => $mode, 'access_state' => 'exempt', 'invoice' => null];
            }

            $invoice = $this->latestCourseInvoice($student, $course);

            if ($invoice) {
                $validity = $this->invoiceValidity($invoice, $school);

                if ($validity['valid']) {
                    return ['allowed' => true, 'reason' => $validity['reason'], 'billing_mode' => $mode, 'access_state' => $validity['state'], 'invoice' => $invoice];
                }

                return ['allowed' => false, 'reason' => $validity['reason'], 'billing_mode' => $mode, 'access_state' => $validity['state'], 'invoice' => $invoice];
            }

            return ['allowed' => false, 'reason' => 'Optional course payment is required for continued access.', 'billing_mode' => $mode, 'access_state' => 'payment_required', 'invoice' => null];
        }

        $status = $this->feeStatus($student, $school);

        return [
            'allowed' => $status['eligible'],
            'reason' => $status['reason'],
            'billing_mode' => $mode,
            'access_state' => $status['state'],
            'invoice' => $status['invoice'],
        ];
    }

    /**
     * Determine whether a library material is an optional paid-course resource.
     */
    public function materialRequiresPaidCourseAccess(Student $student, ?Course $course): bool
    {
        if (! $course) {
            return false;
        }

        if ($this->compulsoryMaterialsAreIncluded($student, $course)) {
            return false;
        }

        return in_array($this->billingMode($course), ['optional_course', 'lms_access'], true);
    }

    public function enrol(Student $student, Course $course, ?int $enrolledBy = null): CourseEnrollment
    {
        $decision = $this->enrolmentDecision($student, $course);

        if (! $decision['allowed']) {
            throw ValidationException::withMessages([
                'course' => $decision['reason'],
            ]);
        }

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
