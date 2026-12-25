<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceRecordResource;
use App\Http\Resources\CourseResource;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\LibraryLoanResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\SchoolResource;
use App\Http\Resources\StudentResource;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\CourseEnrollment;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\LibraryLoan;
use App\Models\Payment;
use App\Models\Student;
use App\Rules\UniquePaymentReference;
use App\Services\FinanceService;
use App\Services\LmsAccessService;
use App\Services\Payments\PaymentService;
use App\Services\ResultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PortalController extends Controller
{
    public function studentProfile(Request $request): JsonResponse
    {
        $student = $this->student($request);
        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section', 'guardians']);

        return response()->json([
            'data' => [
                'student' => new StudentResource($student),
                'school' => new SchoolResource($student->school),
            ],
        ]);
    }

    public function studentResults(Request $request, ResultService $results): JsonResponse
    {
        return $this->resultsPayload($request, $this->student($request), $results);
    }

    public function studentAttendance(Request $request): JsonResponse
    {
        return $this->attendancePayload($request, $this->student($request));
    }

    public function studentInvoices(Request $request): JsonResponse
    {
        $student = $this->student($request);

        $invoices = Invoice::query()
            ->where('student_id', $student->id)
            ->with(['payments' => fn ($query) => $query->latest('id')])
            ->latest()
            ->get();

        return response()->json([
            'student' => $this->studentSummary($student),
            'data' => InvoiceResource::collection($invoices),
        ]);
    }

    public function studentInvoice(Request $request, Invoice $invoice): JsonResponse
    {
        $student = $this->student($request);

        abort_unless((int) $invoice->student_id === (int) $student->id, 403, 'This invoice belongs to another student.');
        abort_unless((int) $invoice->school_id === (int) $student->school_id, 403, 'This invoice belongs to another school.');

        $invoice->load(['student', 'payments' => fn ($query) => $query->latest('id')]);

        return response()->json(['data' => new InvoiceResource($invoice)]);
    }

    public function studentPay(Request $request, Invoice $invoice, FinanceService $finance): JsonResponse
    {
        $student = $this->student($request);

        abort_unless((int) $invoice->student_id === (int) $student->id, 403, 'This invoice belongs to another student.');
        abort_unless((int) $invoice->school_id === (int) $student->school_id, 403, 'This invoice belongs to another school.');

        if ($invoice->status === 'paid') {
            abort(409, 'This invoice is already fully paid.');
        }

        $payment = $finance->recordPayment($invoice, $this->validatedPayment($request, $invoice), $request->user());

        $this->audit('finance.payment_submitted', $payment, "Payment of {$payment->amount} submitted by student via API for invoice {$invoice->invoice_number}");

        return response()->json([
            'message' => 'Your payment was submitted for verification. The invoice balance changes only after the finance office verifies it.',
            'data' => new PaymentResource($payment->load(['invoice', 'student'])),
        ], 201);
    }

    public function studentInitiatePayment(Request $request, Invoice $invoice, PaymentService $payments): JsonResponse
    {
        $student = $this->student($request);

        abort_unless((int) $invoice->student_id === (int) $student->id, 403, 'This invoice belongs to another student.');
        abort_unless((int) $invoice->school_id === (int) $student->school_id, 403, 'This invoice belongs to another school.');

        return $this->initiatePayload($request, $invoice, $payments, 'student');
    }

    public function studentCourses(Request $request, LmsAccessService $access): JsonResponse
    {
        $student = $this->student($request);

        $enrollments = CourseEnrollment::query()
            ->where('student_id', $student->id)
            ->with(['course.instructor', 'course.category'])
            ->latest('enrolled_at')
            ->get();

        $outstanding = $access->currentFeeInvoice($student);
        $feeStatus = $access->feeStatus($student);

        return response()->json([
            'student' => $this->studentSummary($student),
            'has_paid_lms_fee' => $feeStatus['eligible'],
            'lms_fee' => $access->feeAmount($student->school),
            'outstanding_lms_invoice' => $outstanding ? new InvoiceResource($outstanding) : null,
            'lms_fee_status' => [
                'state' => $feeStatus['state'],
                'eligible' => $feeStatus['eligible'],
                'reason' => $feeStatus['reason'],
                'fee_required' => $feeStatus['fee_required'],
                'exempt' => $feeStatus['exempt'],
                'valid_until' => $feeStatus['valid_until'],
                'grace_until' => $feeStatus['grace_until'],
                'renewal_required' => $feeStatus['renewal_required'],
            ],
            'lms_policy' => $student->school ? $access->policy($student->school) : null,
            'data' => $enrollments->map(fn (CourseEnrollment $enrollment) => [
                'id' => $enrollment->id,
                'status' => $enrollment->status,
                'enrolled_at' => $enrollment->enrolled_at?->toIso8601String(),
                'completed_at' => $enrollment->completed_at?->toIso8601String(),
                'access' => $enrollment->course
                    ? (function () use ($access, $student, $enrollment): array {
                        $decision = $access->accessDecision($student, $enrollment->course, $enrollment);

                        return [
                            'allowed' => $decision['allowed'],
                            'state' => $decision['access_state'],
                            'reason' => $decision['reason'],
                            'billing_mode' => $decision['billing_mode'],
                        ];
                    })()
                    : null,
                'course' => $enrollment->course ? (new CourseResource($enrollment->course))->resolve($request) : null,
            ])->values(),
        ]);
    }

    public function parentChildren(Request $request): JsonResponse
    {
        $guardian = $this->guardian($request);

        $children = $guardian->students()
            ->with(['activeEnrollment.gradeLevel', 'activeEnrollment.section'])
            ->get();

        return response()->json([
            'guardian' => [
                'id' => $guardian->id,
                'full_name' => $guardian->full_name,
                'phone' => $guardian->phone,
                'phone_verified' => $guardian->isVerified(),
            ],
            'data' => StudentResource::collection($children),
        ]);
    }

    public function studentLibraryLoans(Request $request): JsonResponse
    {
        return $this->libraryLoansPayload($request, $this->student($request));
    }

    public function parentLibraryLoans(Request $request, Student $student): JsonResponse
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

        return $this->libraryLoansPayload($request, $student);
    }

    public function parentResults(Request $request, Student $student, ResultService $results): JsonResponse
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

        return $this->resultsPayload($request, $student, $results);
    }

    public function parentAttendance(Request $request, Student $student): JsonResponse
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

        return $this->attendancePayload($request, $student);
    }

    public function parentInvoices(Request $request, Student $student): JsonResponse
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

        $invoices = Invoice::query()
            ->where('student_id', $student->id)
            ->with(['payments' => fn ($query) => $query->latest('id')])
            ->latest()
            ->get();

        return response()->json([
            'student' => $this->studentSummary($student),
            'data' => InvoiceResource::collection($invoices),
        ]);
    }

    public function parentPay(Request $request, Student $student, Invoice $invoice, FinanceService $finance): JsonResponse
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

        abort_unless((int) $invoice->student_id === (int) $student->id, 403, 'This invoice does not belong to the selected child.');
        abort_unless((int) $invoice->school_id === (int) $student->school_id, 403, 'This invoice belongs to another school.');

        if ($invoice->status === 'paid') {
            abort(409, 'This invoice is already fully paid.');
        }

        $payment = $finance->recordPayment($invoice, $this->validatedPayment($request, $invoice), $request->user());

        $this->audit('finance.payment_submitted', $payment, "Payment of {$payment->amount} submitted by guardian via API for invoice {$invoice->invoice_number}");

        return response()->json([
            'message' => 'Your payment was submitted for verification. The invoice balance changes only after the finance office verifies it.',
            'data' => new PaymentResource($payment->load(['invoice', 'student'])),
        ], 201);
    }

    public function parentInitiatePayment(Request $request, Student $student, Invoice $invoice, PaymentService $payments): JsonResponse
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

        abort_unless((int) $invoice->student_id === (int) $student->id, 403, 'This invoice does not belong to the selected child.');
        abort_unless((int) $invoice->school_id === (int) $student->school_id, 403, 'This invoice belongs to another school.');

        return $this->initiatePayload($request, $invoice, $payments, 'guardian');
    }

    /**
     * @return array<string, mixed>
     */
    protected function initiatePayload(Request $request, Invoice $invoice, PaymentService $payments, string $channel): JsonResponse
    {
        if ($invoice->status === 'paid') {
            abort(409, 'This invoice is already fully paid.');
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$invoice->balance],
            'payer_phone' => ['nullable', 'string', 'max:30'],
        ], [
            'amount.max' => 'The payment cannot exceed the outstanding balance of '.number_format((float) $invoice->balance, 2).' ETB.',
        ]);

        $result = $payments->initiateOnlinePayment($invoice, [
            'amount' => (float) $data['amount'],
            'currency' => $invoice->currency ?: 'ETB',
            'phone' => $data['payer_phone'] ?? $request->user()->phone,
            'channel' => $channel,
        ], $request->user());

        /** @var Payment $payment */
        $payment = $result['payment'];

        $this->audit(
            'finance.payment_initiated',
            $payment,
            "Online payment initiated via {$result['gateway']} ({$result['mode']}) for invoice {$invoice->invoice_number}"
        );

        return response()->json([
            'message' => $result['message'],
            'gateway' => [
                'name' => $result['gateway'],
                'mode' => $result['mode'],
                'status' => $result['status'],
            ],
            'redirect_url' => $result['redirect_url'],
            'provider_reference' => $result['provider_reference'],
            'data' => new PaymentResource($payment->load(['invoice', 'student'])),
        ], 201);
    }

    protected function resultsPayload(Request $request, Student $student, ResultService $results): JsonResponse
    {
        $student->load(['activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        $years = AcademicYear::query()->orderByDesc('start_date')->get();
        $requestedYearId = $request->integer('academic_year_id');
        $year = $requestedYearId
            ? $years->firstWhere('id', $requestedYearId)
            : ($years->firstWhere('is_current', true) ?? $years->first());

        if ($requestedYearId && ! $year) {
            abort(404, 'The requested academic year was not found.');
        }

        $terms = $year
            ? AcademicTerm::query()->where('academic_year_id', $year->id)->orderBy('sequence')->get()
            : collect();

        return response()->json([
            'student' => $this->studentSummary($student),
            'academic_year' => $year ? [
                'id' => $year->id,
                'name' => $year->name,
                'is_current' => (bool) $year->is_current,
            ] : null,
            'annual' => $this->formatSummary($results->summary($student, $year?->id)),
            'terms' => $terms->map(fn (AcademicTerm $term) => [
                'id' => $term->id,
                'name' => $term->name,
                'sequence' => $term->sequence,
                'is_current' => (bool) $term->is_current,
                'summary' => $this->formatSummary($results->summary($student, $year?->id, $term->id)),
            ])->values(),
            'attendance_rate' => $results->attendanceRate($student, $year),
        ]);
    }

    protected function attendancePayload(Request $request, Student $student): JsonResponse
    {
        $query = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->with(['session.subject', 'session.section']);

        $perPage = min(max($request->integer('per_page', 30), 1), 100);
        $records = $query->latest('id')->paginate($perPage)->withQueryString();

        $totals = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total);

        $total = (int) $totals->sum();
        $present = (int) ($totals['present'] ?? 0) + (int) ($totals['late'] ?? 0);

        return response()->json([
            'student' => $this->studentSummary($student),
            'totals' => [
                'present' => (int) ($totals['present'] ?? 0),
                'late' => (int) ($totals['late'] ?? 0),
                'absent' => (int) ($totals['absent'] ?? 0),
                'excused' => (int) ($totals['excused'] ?? 0),
                'total' => $total,
            ],
            'percentage' => $total > 0 ? round($present / $total * 100, 1) : null,
            'data' => AttendanceRecordResource::collection($records->items()),
            'meta' => [
                'current_page' => $records->currentPage(),
                'per_page' => $records->perPage(),
                'total' => $records->total(),
                'last_page' => $records->lastPage(),
            ],
        ]);
    }

    protected function libraryLoansPayload(Request $request, Student $student): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([
                LibraryLoan::STATUS_BORROWED,
                LibraryLoan::STATUS_RETURNED,
                LibraryLoan::STATUS_LOST,
            ])],
        ]);

        $query = LibraryLoan::query()
            ->where('student_id', $student->id)
            ->with(['copy.title']);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 100);
        $records = $query->latest('id')->paginate($perPage)->withQueryString();

        $activeLoans = LibraryLoan::query()
            ->where('student_id', $student->id)
            ->where('status', LibraryLoan::STATUS_BORROWED)
            ->with(['copy.title'])
            ->get();
        $overdueLoans = $activeLoans->filter(fn (LibraryLoan $loan) => $loan->isOverdue());

        return response()->json([
            'student' => $this->studentSummary($student),
            'summary' => [
                'active' => $activeLoans->count(),
                'overdue' => $overdueLoans->count(),
                'estimated_fine_total' => round(
                    $overdueLoans->sum(fn (LibraryLoan $loan) => $loan->estimatedFine()),
                    2,
                ),
            ],
            'data' => LibraryLoanResource::collection($records->items()),
            'meta' => [
                'current_page' => $records->currentPage(),
                'per_page' => $records->perPage(),
                'total' => $records->total(),
                'last_page' => $records->lastPage(),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    protected function formatSummary(array $summary): array
    {
        $summary['rows'] = array_map(function (array $row) {
            unset($row['subject']);

            $row['exams'] = array_map(function (array $exam) {
                if (isset($exam['date']) && $exam['date'] instanceof \DateTimeInterface) {
                    $exam['date'] = $exam['date']->format('Y-m-d');
                }

                return $exam;
            }, $row['exams']);

            return $row;
        }, $summary['rows']);

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatedPayment(Request $request, Invoice $invoice): array
    {
        $method = $request->input('method');

        return $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$invoice->balance],
            'method' => ['required', Rule::in(Payment::METHODS)],
            'provider_transaction_id' => [
                'nullable',
                'string',
                'max:120',
                new UniquePaymentReference((int) $invoice->school_id, is_string($method) ? $method : null),
            ],
            'reference' => ['nullable', 'string', 'max:120'],
            'payer_phone' => ['nullable', 'string', 'max:30'],
            'paid_at' => ['nullable', 'date', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'amount.max' => 'The payment cannot exceed the outstanding balance on this invoice.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function studentSummary(Student $student): array
    {
        $student->loadMissing(['activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        return [
            'id' => $student->id,
            'student_number' => $student->student_number,
            'full_name' => $student->fullName(),
            'grade_level' => $student->activeEnrollment?->gradeLevel?->name,
            'section' => $student->activeEnrollment?->section?->name,
        ];
    }

    protected function student(Request $request): Student
    {
        $student = Student::query()
            ->where('user_id', $request->user()->id)
            ->with('school')
            ->first();

        abort_unless($student, 403, 'No student record is linked to your account. Contact the registrar.');

        return $student;
    }

    protected function guardian(Request $request): Guardian
    {
        $guardian = Guardian::query()->where('user_id', $request->user()->id)->first();

        abort_unless($guardian, 403, 'No guardian profile is linked to your account. Contact the school registrar.');

        return $guardian;
    }

    protected function authorizeChild(Guardian $guardian, Student $student): void
    {
        abort_unless(
            $guardian->students()->where('students.id', $student->id)->exists(),
            403,
            'This student is not linked to your guardian account.',
        );
    }
}
