<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\PortalOnlinePaymentRequest;
use App\Http\Requests\PortalPaymentRequest;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\CourseEnrollment;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Student;
use App\Services\FinanceService;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentService;
use App\Services\ResultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ParentPortalController extends Controller
{
    public function index(Request $request): View
    {
        $guardian = $this->guardian($request);
        $children = $guardian->students()->with(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section'])->get();

        return view('portal.parent.index', [
            'guardian' => $guardian,
            'children' => $children,
        ]);
    }

    public function show(Request $request, Student $student, ResultService $results): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        $year = AcademicYear::query()->where('is_current', true)->first()
            ?? AcademicYear::query()->orderByDesc('start_date')->first();

        $term = $year ? AcademicTerm::query()->where('academic_year_id', $year->id)->where('is_current', true)->first() : null;

        $invoices = Invoice::query()
            ->where('student_id', $student->id)
            ->latest()
            ->get();

        return view('portal.parent.show', [
            'guardian' => $guardian,
            'student' => $student,
            'year' => $year,
            'term' => $term,
            'summary' => $results->summary($student, $year?->id),
            'attendanceRate' => $results->attendanceRate($student, $year),
            'invoices' => $invoices,
            'outstanding' => (float) $invoices->sum('balance'),
            'courses' => CourseEnrollment::query()
                ->where('student_id', $student->id)
                ->with('course')
                ->latest('enrolled_at')
                ->get(),
        ]);
    }

    public function results(Request $request, Student $student, ResultService $results): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        $years = AcademicYear::query()->orderByDesc('start_date')->get();
        $year = $request->integer('academic_year_id')
            ? $years->firstWhere('id', $request->integer('academic_year_id'))
            : ($years->firstWhere('is_current', true) ?? $years->first());

        $terms = $year ? AcademicTerm::query()->where('academic_year_id', $year->id)->orderBy('sequence')->get() : collect();

        return view('portal.parent.results', [
            'guardian' => $guardian,
            'student' => $student,
            'years' => $years,
            'year' => $year,
            'terms' => $terms,
            'annual' => $results->summary($student, $year?->id),
            'termSummaries' => $terms->mapWithKeys(fn (AcademicTerm $term) => [
                $term->id => $results->summary($student, $year?->id, $term->id),
            ]),
            'attendanceRate' => $results->attendanceRate($student, $year),
        ]);
    }

    public function attendance(Request $request, Student $student): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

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

        return view('portal.parent.attendance', [
            'guardian' => $guardian,
            'student' => $student,
            'records' => $records,
            'totals' => $totals,
            'percentage' => $total > 0
                ? round(((int) ($totals['present'] ?? 0) + (int) ($totals['late'] ?? 0)) / $total * 100, 1)
                : null,
        ]);
    }

    public function invoice(Request $request, Student $student, Invoice $invoice, PaymentManager $payments): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

        abort_unless((int) $invoice->student_id === (int) $student->id, 403, 'This invoice does not belong to the selected child.');

        $invoice->load(['payments' => fn ($query) => $query->latest('id')]);

        return view('portal.invoice', [
            'student' => $student,
            'invoice' => $invoice,
            'backRoute' => route('portal.parent.show', $student),
            'paymentRoute' => route('portal.parent.invoices.pay', [$student, $invoice]),
            'initiateRoute' => route('portal.parent.invoices.initiate', [$student, $invoice]),
            'onlinePayment' => $this->onlinePaymentStatus($payments, $student),
        ]);
    }

    public function payInvoice(PortalPaymentRequest $request, Student $student, Invoice $invoice, FinanceService $finance): RedirectResponse
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

        abort_unless((int) $invoice->student_id === (int) $student->id, 403, 'This invoice does not belong to the selected child.');

        if ($invoice->status === 'paid') {
            return back()->with('error', 'This invoice is already fully paid.');
        }

        $payment = $finance->recordPayment($invoice, $request->validated(), $request->user());

        $this->audit('finance.payment_submitted', $payment, "Payment of {$payment->amount} submitted by guardian for invoice {$invoice->invoice_number}");

        return redirect()->route('portal.parent.invoices.show', [$student, $invoice])
            ->with('success', 'Your payment was submitted for verification. The invoice balance changes only after the finance office verifies it.');
    }

    public function initiatePayment(PortalOnlinePaymentRequest $request, Student $student, Invoice $invoice, PaymentService $payments): RedirectResponse
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student);

        abort_unless((int) $invoice->student_id === (int) $student->id, 403, 'This invoice does not belong to the selected child.');

        if ($invoice->status === 'paid') {
            return back()->with('error', 'This invoice is already fully paid.');
        }

        $data = $request->validated();

        $result = $payments->initiateOnlinePayment($invoice, [
            'amount' => (float) $data['amount'],
            'currency' => $invoice->currency ?: 'ETB',
            'phone' => $data['payer_phone'] ?? $request->user()->phone,
            'channel' => 'guardian',
        ], $request->user());

        $this->audit(
            'finance.payment_initiated',
            $result['payment'],
            "Online payment initiated via {$result['gateway']} ({$result['mode']}) for invoice {$invoice->invoice_number}"
        );

        return redirect()->route('portal.parent.invoices.show', [$student, $invoice])
            ->with('success', $result['message'])
            ->with('online_redirect_url', $result['redirect_url']);
    }

    protected function guardian(Request $request): Guardian
    {
        $guardian = Guardian::query()->where('user_id', $request->user()->id)->first();

        abort_unless($guardian, 403, 'No guardian profile is linked to your account. Contact the school registrar.');

        return $guardian;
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

    protected function authorizeChild(Guardian $guardian, Student $student): void
    {
        abort_unless(
            $guardian->students()->where('students.id', $student->id)->exists(),
            403,
            'This student is not linked to your guardian account.',
        );
    }
}
