<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Rules\UniquePaymentReference;
use App\Services\FinanceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $this->schoolId();

        $query = Payment::query()
            ->with(['invoice', 'student', 'verifier', 'submittedBy']);

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($method = $request->string('method')->toString()) {
            $query->where('method', $method);
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhere('provider_transaction_id', 'like', "%{$search}%")
                    ->orWhere('receipt_number', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($student) => $student
                        ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('student_number', 'like', "%{$search}%"));
            });
        }

        $base = Payment::query();

        return view('finance.payments.index', [
            'payments' => $query->latest()->paginate(20)->withQueryString(),
            'methods' => Payment::METHODS,
            'stats' => [
                'pending' => (clone $base)->where('status', 'pending')->count(),
                'pending_amount' => (float) (clone $base)->where('status', 'pending')->sum('amount'),
                'verified' => (clone $base)->where('status', 'verified')->count(),
                'verified_amount' => (float) (clone $base)->where('status', 'verified')->sum('amount'),
                'rejected' => (clone $base)->where('status', 'rejected')->count(),
            ],
            'canVerify' => $request->user()->hasPermission('finance.verify'),
        ]);
    }

    public function store(Request $request, Invoice $invoice, FinanceService $finance): RedirectResponse
    {
        $this->ensureTenant($invoice);

        if ($invoice->status === 'paid') {
            return back()->with('error', 'This invoice is already fully paid.');
        }

        $method = $request->input('method');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$invoice->balance],
            'method' => ['required', Rule::in(Payment::METHODS)],
            'provider_transaction_id' => [
                'nullable',
                'string',
                'max:120',
                new UniquePaymentReference($invoice->school_id, is_string($method) ? $method : null),
            ],
            'reference' => ['nullable', 'string', 'max:120'],
            'payer_phone' => ['nullable', 'string', 'max:30'],
            'paid_at' => ['nullable', 'date', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'amount.max' => 'The payment cannot exceed the outstanding balance of '.number_format((float) $invoice->balance, 2).' ETB.',
        ]);

        $payment = $finance->recordPayment($invoice, $data, $request->user());

        $this->audit('finance.payment_submitted', $payment, "Payment of {$payment->amount} submitted for invoice {$invoice->invoice_number}");

        return back()->with('success', 'Payment recorded as pending. A finance officer must verify it before the invoice balance changes.');
    }

    public function verify(Request $request, Payment $payment, FinanceService $finance): RedirectResponse
    {
        $this->ensureTenant($payment);

        $payment->load('invoice');

        if ($payment->status !== 'pending') {
            return back()->with('error', 'Only pending payments can be verified.');
        }

        $payment = $finance->verifyPayment($payment, $request->user());

        $this->audit('finance.payment_verified', $payment, "Payment {$payment->receipt_number} verified");

        return back()->with('success', 'Payment verified and the invoice balance updated.');
    }

    public function reject(Request $request, Payment $payment, FinanceService $finance): RedirectResponse
    {
        $this->ensureTenant($payment);

        if ($payment->status !== 'pending') {
            return back()->with('error', 'Only pending payments can be rejected.');
        }

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ]);

        $payment = $finance->rejectPayment($payment, $request->user(), $data['rejection_reason']);

        $this->audit('finance.payment_rejected', $payment, "Payment rejected: {$data['rejection_reason']}");

        return back()->with('success', 'Payment rejected. The student or guardian can submit a corrected reference.');
    }

    public function releaseReference(Payment $payment, FinanceService $finance): RedirectResponse
    {
        $this->ensureTenant($payment);

        if ($payment->status !== 'rejected') {
            return back()->with('error', 'Only rejected payments can have their provider transaction reference released.');
        }

        $reference = $payment->provider_transaction_id;

        if (blank($reference)) {
            return back()->with('error', 'This payment has no provider transaction reference to release.');
        }

        $finance->releasePaymentReference($payment);

        $this->audit(
            'finance.payment_reference_released',
            $payment,
            "Provider transaction reference released on rejected payment #{$payment->id}: {$reference}",
            ['provider_transaction_id' => $reference],
            ['provider_transaction_id' => null],
        );

        return back()->with('success', 'Provider transaction reference released. The same transaction ID can now be submitted on a new payment.');
    }

    public function receipt(Payment $payment): Response
    {
        $this->ensureTenant($payment);

        if ($payment->status !== 'verified') {
            abort(404, 'A receipt is only available for verified payments.');
        }

        $payment->load(['invoice.student.school', 'student.school', 'verifier', 'invoice']);

        $school = $payment->student?->school ?? School::query()->find($payment->school_id);

        $pdf = Pdf::loadView('finance.payments.receipt-pdf', [
            'payment' => $payment,
            'invoice' => $payment->invoice,
            'student' => $payment->student,
            'school' => $school,
            'generatedAt' => now(),
        ])->setPaper('a5', 'landscape');

        return $pdf->download('receipt-'.$payment->receipt_number.'.pdf');
    }
}
