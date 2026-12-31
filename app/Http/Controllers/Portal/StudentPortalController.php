<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\PortalOnlinePaymentRequest;
use App\Http\Requests\PortalPaymentRequest;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\CourseEnrollment;
use App\Models\Invoice;
use App\Models\Student;
use App\Services\FinanceService;
use App\Services\LmsAccessService;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentService;
use App\Services\ResultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentPortalController extends Controller
{
    public function courses(Request $request, LmsAccessService $access): View
    {
        $student = $this->student($request);

        $enrollments = CourseEnrollment::query()
            ->where('student_id', $student->id)
            ->with(['course.instructor', 'course.category', 'course.lessons'])
            ->latest('enrolled_at')
            ->get();

        return view('portal.student.courses', [
            'student' => $student,
            'enrollments' => $enrollments,
            'hasPaidLmsFee' => $access->hasPaidFee($student),
            'lmsFee' => (float) $student->school?->setting('lms_access_fee', 500),
            'outstandingLmsInvoice' => $access->currentFeeInvoice($student),
            'feeStatus' => $access->feeStatus($student),
            'lmsPolicy' => $student->school ? $access->policy($student->school) : null,
            'courseAccess' => $enrollments->mapWithKeys(fn (CourseEnrollment $enrollment) => [
                $enrollment->id => $enrollment->course
                    ? $access->accessDecision($student, $enrollment->course, $enrollment)
                    : null,
            ]),
        ]);
    }

    public function results(Request $request, ResultService $results): View
    {
        $student = $this->student($request);

        $student->load(['activeEnrollment.gradeLevel', 'activeEnrollment.section', 'school']);

        $years = AcademicYear::query()->orderByDesc('start_date')->get();
        $year = $request->integer('academic_year_id')
            ? $years->firstWhere('id', $request->integer('academic_year_id'))
            : ($years->firstWhere('is_current', true) ?? $years->first());

        $terms = $year ? AcademicTerm::query()->where('academic_year_id', $year->id)->orderBy('sequence')->get() : collect();

        return view('portal.student.results', [
            'student' => $student,
            'years' => $years,
            'year' => $year,
            'terms' => $terms,
            'annual' => $results->summary($student, $year?->id),
            'rank' => $results->studentRank($student, $year?->id),
            'termSummaries' => $terms->mapWithKeys(fn (AcademicTerm $term) => [
                $term->id => $results->summary($student, $year?->id, $term->id),
            ]),
            'attendanceRate' => $results->attendanceRate($student, $year),
        ]);
    }

    public function attendance(Request $request): View
    {
        $student = $this->student($request);

        $records = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->with(['session.subject', 'session.section.gradeLevel'])
            ->latest('id')
            ->paginate(30);

        $totals = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $total = (int) $totals->sum();

        return view('portal.student.attendance', [
            'student' => $student,
            'records' => $records,
            'totals' => $totals,
            'percentage' => $total > 0
                ? round(((int) ($totals['present'] ?? 0) + (int) ($totals['late'] ?? 0)) / $total * 100, 1)
                : null,
        ]);
    }

    public function invoice(Request $request, Invoice $invoice, PaymentManager $payments, LmsAccessService $access): View
    {
        $student = $this->student($request);

        abort_unless((int) $invoice->student_id === (int) $student->id, 403, 'This invoice belongs to another student.');
        abort_unless((int) $invoice->school_id === (int) $student->school_id, 403, 'This invoice belongs to another school.');

        $invoice->load(['payments' => fn ($query) => $query->latest('id')]);

        $isFeeInvoice = in_array($invoice->category, ['lms', 'optional_course'], true);

        return view('portal.invoice', [
            'student' => $student,
            'invoice' => $invoice,
            'backRoute' => route('portal.student.courses'),
            'paymentRoute' => route('portal.student.invoices.pay', $invoice),
            'initiateRoute' => route('portal.student.invoices.initiate', $invoice),
            'onlinePayment' => $this->onlinePaymentStatus($payments, $student),
            'feeStatus' => $isFeeInvoice ? $access->feeStatus($student) : null,
            'lmsPolicy' => $isFeeInvoice && $student->school ? $access->policy($student->school) : null,
        ]);
    }

    public function payInvoice(PortalPaymentRequest $request, Invoice $invoice, FinanceService $finance): RedirectResponse
    {
        $student = $this->student($request);

        abort_unless((int) $invoice->student_id === (int) $student->id, 403, 'This invoice belongs to another student.');
        abort_unless((int) $invoice->school_id === (int) $student->school_id, 403, 'This invoice belongs to another school.');

        if ($invoice->status === 'paid') {
            return back()->with('error', 'This invoice is already fully paid.');
        }

        $payment = $finance->recordPayment($invoice, $request->validated(), $request->user());

        $this->audit('finance.payment_submitted', $payment, "Payment of {$payment->amount} submitted by student for invoice {$invoice->invoice_number}");

        return redirect()->route('portal.student.invoices.show', $invoice)
            ->with('success', 'Your payment was submitted for verification. The invoice balance changes only after the finance office verifies it.');
    }

    public function initiatePayment(PortalOnlinePaymentRequest $request, Invoice $invoice, PaymentService $payments): RedirectResponse
    {
        $student = $this->student($request);

        abort_unless((int) $invoice->student_id === (int) $student->id, 403, 'This invoice belongs to another student.');
        abort_unless((int) $invoice->school_id === (int) $student->school_id, 403, 'This invoice belongs to another school.');

        if ($invoice->status === 'paid') {
            return back()->with('error', 'This invoice is already fully paid.');
        }

        $data = $request->validated();

        $result = $payments->initiateOnlinePayment($invoice, [
            'amount' => (float) $data['amount'],
            'currency' => $invoice->currency ?: 'ETB',
            'phone' => $data['payer_phone'] ?? $request->user()->phone,
            'channel' => 'student',
        ], $request->user());

        $this->audit(
            'finance.payment_initiated',
            $result['payment'],
            "Online payment initiated via {$result['gateway']} ({$result['mode']}) for invoice {$invoice->invoice_number}"
        );

        return redirect()->route('portal.student.invoices.show', $invoice)
            ->with('success', $result['message'])
            ->with('online_redirect_url', $result['redirect_url']);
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

    /**
     * @return array{available: bool, gateway: ?string, mode: ?string, reason: ?string}
     */
    protected function onlinePaymentStatus(PaymentManager $payments, Student $student): array
    {
        $schoolId = $student->school_id ? (int) $student->school_id : null;
        $gateway = $payments->gatewayFor($schoolId);

        return [
            'available' => $gateway !== null,
            'gateway' => $gateway?->name(),
            'mode' => $gateway?->mode(),
            'reason' => $gateway ? null : $payments->unconfiguredReason($schoolId),
        ];
    }
}
