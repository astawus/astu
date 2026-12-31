<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TimetableController;
use App\Http\Requests\PortalOnlinePaymentRequest;
use App\Http\Requests\PortalPaymentRequest;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\CourseEnrollment;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\PdfExport;
use App\Models\Student;
use App\Services\FinanceService;
use App\Services\ParentPortalService;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentService;
use App\Services\PdfExportService;
use App\Services\ResultService;
use App\Services\TimetableService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

    public function show(Request $request, Student $student, ResultService $results, ParentPortalService $portal): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'overview');

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        $year = $this->currentYear();
        $term = $year ? AcademicTerm::query()->where('academic_year_id', $year->id)->where('is_current', true)->first() : null;

        $invoices = Invoice::query()
            ->where('student_id', $student->id)
            ->latest()
            ->get();

        $link = $guardian->students()->where('students.id', $student->id)->first();

        return view('portal.parent.show', [
            'guardian' => $guardian,
            'student' => $student,
            'year' => $year,
            'term' => $term,
            'summary' => $results->summary($student, $year?->id),
            'attendanceRate' => $results->attendanceRate($student, $year),
            'attendanceTotals' => AttendanceRecord::query()
                ->where('student_id', $student->id)
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
            'invoices' => $invoices,
            'outstanding' => (float) $invoices->sum('balance'),
            'relationship' => $link?->pivot?->relationship,
            'isPrimary' => (bool) ($link?->pivot?->is_primary ?? false),
            'courses' => CourseEnrollment::query()
                ->where('student_id', $student->id)
                ->with('course')
                ->latest('enrolled_at')
                ->get(),
            'assignmentSummary' => $portal->assignments($student),
            'learningSummary' => $portal->learning($student),
            'latestAnnouncements' => $portal->latestAnnouncements($student, 3),
            'smsCount' => $portal->smsHistoryCount($guardian, $student),
        ]);
    }

    public function results(Request $request, Student $student, ResultService $results, PdfExportService $exports): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'results');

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
            'rank' => $results->studentRank($student, $year?->id),
            'marks' => $results->publishedMarks($student, $year?->id),
            'termSummaries' => $terms->mapWithKeys(fn (AcademicTerm $term) => [
                $term->id => $results->summary($student, $year?->id, $term->id),
            ]),
            'attendanceRate' => $results->attendanceRate($student, $year),
            'pdfExports' => $exports->recentFor($student, $request->user()),
        ]);
    }

    public function reportCard(Request $request, Student $student, ResultService $results, PdfExportService $exports): Response
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'report-card');

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        ['year' => $year, 'term' => $term] = $exports->resolveReportParameters(
            $student,
            $request->integer('academic_year_id') ?: null,
            $request->integer('academic_term_id') ?: null,
        );

        $pdf = Pdf::loadView('results.pdf.report-card', $exports->reportCardData($student, $year, $term, $results))
            ->setPaper('a4');

        return $pdf->download('report-card-'.$student->student_number.'.pdf');
    }

    public function queueReportCard(Request $request, Student $student, PdfExportService $exports): RedirectResponse
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'report-card');

        $data = $request->validate([
            'academic_year_id' => ['nullable', 'integer'],
            'academic_term_id' => ['nullable', 'integer'],
        ]);

        ['year' => $year, 'term' => $term] = $exports->resolveReportParameters(
            $student,
            isset($data['academic_year_id']) ? (int) $data['academic_year_id'] : null,
            isset($data['academic_term_id']) ? (int) $data['academic_term_id'] : null,
        );

        $params = [
            'academic_year_id' => $year?->id,
            'academic_term_id' => $term?->id,
        ];

        $export = $exports->queue($student, PdfExport::TYPE_REPORT_CARD, $request->user(), $params);
        $export->refresh();

        $message = match ($export->status) {
            PdfExport::STATUS_COMPLETED => 'Report card PDF generated. Download it from the PDF downloads panel below.',
            PdfExport::STATUS_FAILED => 'Report card PDF generation failed. See the PDF downloads panel below for details.',
            default => 'Report card PDF queued. Refresh this page to check status and download when ready.',
        };

        return redirect()
            ->route('portal.parent.results', array_filter([
                'student' => $student,
                'academic_year_id' => $params['academic_year_id'],
            ]))
            ->with('success', $message);
    }

    public function attendance(Request $request, Student $student): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'attendance');

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['present', 'late', 'absent', 'excused'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $status = $filters['status'] ?? null;
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        $records = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->with(['session.subject', 'session.section.gradeLevel'])
            ->when($status, fn ($query, $status) => $query->where('status', $status))
            ->when($from, fn ($query, $from) => $query->whereHas('session', fn ($session) => $session->whereDate('date', '>=', $from)))
            ->when($to, fn ($query, $to) => $query->whereHas('session', fn ($session) => $session->whereDate('date', '<=', $to)))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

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
            'filters' => compact('status', 'from', 'to'),
            'percentage' => $total > 0
                ? round(((int) ($totals['present'] ?? 0) + (int) ($totals['late'] ?? 0)) / $total * 100, 1)
                : null,
        ]);
    }

    public function timetable(Request $request, Student $student, ParentPortalService $portal): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'timetable');

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        return view('portal.parent.timetable', [
            'guardian' => $guardian,
            'student' => $student,
            'days' => TimetableController::DAYS,
            ...$portal->timetable($student),
        ]);
    }

    public function timetablePdf(Request $request, Student $student, ParentPortalService $portal, TimetableService $timetable): Response
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'timetable');

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);
        $data = $portal->timetable($student);

        $pdf = Pdf::loadView('timetable.pdf.timetable', [
            'school' => $student->school,
            'year' => $data['year'],
            'section' => $data['section'],
            'student' => $student,
            'days' => TimetableController::DAYS,
            'slots' => $timetable->grid($data['sessions']),
            'sessionCount' => $data['sessions']->count(),
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        $filename = 'timetable-'.(Str::slug(($student->student_number ?? 'student').'-'.$student->fullName()) ?: 'student').'.pdf';

        return $pdf->download($filename);
    }

    public function assignments(Request $request, Student $student, ParentPortalService $portal): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'assignments');

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        return view('portal.parent.assignments', [
            'guardian' => $guardian,
            'student' => $student,
            'assignmentSummary' => $portal->assignments($student),
        ]);
    }

    public function learning(Request $request, Student $student, ParentPortalService $portal): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'learning');

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        return view('portal.parent.learning', [
            'guardian' => $guardian,
            'student' => $student,
            'learningSummary' => $portal->learning($student),
        ]);
    }

    public function resources(Request $request, Student $student, ParentPortalService $portal): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'resources');

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        return view('portal.parent.resources', [
            'guardian' => $guardian,
            'student' => $student,
            ...$portal->resources($student),
        ]);
    }

    public function payments(Request $request, Student $student, ParentPortalService $portal): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'payments');

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        return view('portal.parent.payments', [
            'guardian' => $guardian,
            'student' => $student,
            ...$portal->payments($student),
        ]);
    }

    public function announcements(Request $request, Student $student, ParentPortalService $portal): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'announcements');

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        return view('portal.parent.announcements', [
            'guardian' => $guardian,
            'student' => $student,
            'announcements' => $portal->announcements($student),
        ]);
    }

    public function teachers(Request $request, Student $student, ParentPortalService $portal): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'teachers');

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        return view('portal.parent.teachers', [
            'guardian' => $guardian,
            'student' => $student,
            ...$portal->teachers($student, $request->user(), (int) $student->school_id),
        ]);
    }

    public function notifications(Request $request, Student $student, ParentPortalService $portal): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'sms-history');

        $student->load(['school', 'activeEnrollment.gradeLevel', 'activeEnrollment.section']);

        return view('portal.parent.notifications', [
            'guardian' => $guardian,
            'student' => $student,
            'messages' => $portal->smsHistory($guardian, $student),
        ]);
    }

    public function invoice(Request $request, Student $student, Invoice $invoice, PaymentManager $payments): View
    {
        $guardian = $this->guardian($request);
        $this->authorizeChild($guardian, $student, 'invoice');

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
        $this->authorizeChild($guardian, $student, 'invoice-payment');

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
        $this->authorizeChild($guardian, $student, 'invoice-payment');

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

    protected function currentYear(): ?AcademicYear
    {
        return AcademicYear::query()->where('is_current', true)->first()
            ?? AcademicYear::query()->orderByDesc('start_date')->first();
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

    protected function authorizeChild(Guardian $guardian, Student $student, string $section = 'portal'): void
    {
        abort_unless(
            $guardian->students()->where('students.id', $student->id)->exists(),
            403,
            'This student is not linked to your guardian account.',
        );

        $this->ensureTenant($student);

        $this->audit(
            'portal.parent.child_accessed',
            $student,
            "Guardian {$guardian->full_name} accessed {$student->fullName()} ({$section})",
        );
    }
}
