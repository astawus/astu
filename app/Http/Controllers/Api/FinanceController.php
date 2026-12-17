<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\PaymentResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Rules\UniquePaymentReference;
use App\Services\FinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FinanceController extends Controller
{
    public function invoices(Request $request): AnonymousResourceCollection
    {
        $this->schoolId();

        $query = Invoice::query()->with(['student', 'payments']);

        if ($studentId = $request->integer('student_id')) {
            $query->where('student_id', $studentId);
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($category = $request->string('category')->toString()) {
            $query->where('category', $category);
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($inner) use ($search) {
                $inner->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($student) => $student
                        ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('student_number', 'like', "%{$search}%"));
            });
        }

        $perPage = min(max($request->integer('per_page', 25), 1), 100);

        return InvoiceResource::collection(
            $query->latest()->paginate($perPage)->withQueryString()
        );
    }

    public function invoice(Invoice $invoice): InvoiceResource
    {
        $this->ensureTenant($invoice);

        $invoice->load([
            'student',
            'payments' => fn ($query) => $query->latest('id'),
            'payments.verifier',
            'payments.student',
        ]);

        return new InvoiceResource($invoice);
    }

    public function payments(Request $request): AnonymousResourceCollection
    {
        $this->schoolId();

        $query = Payment::query()->with(['invoice', 'student', 'verifier']);

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($method = $request->string('method')->toString()) {
            $query->where('method', $method);
        }

        if ($studentId = $request->integer('student_id')) {
            $query->where('student_id', $studentId);
        }

        if ($search = trim((string) $request->string('q'))) {
            $query->where(function ($inner) use ($search) {
                $inner->where('reference', 'like', "%{$search}%")
                    ->orWhere('provider_transaction_id', 'like', "%{$search}%")
                    ->orWhere('receipt_number', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 25), 1), 100);

        return PaymentResource::collection(
            $query->latest()->paginate($perPage)->withQueryString()
        );
    }

    public function submitPayment(Request $request, Invoice $invoice, FinanceService $finance): JsonResponse
    {
        $this->ensureTenant($invoice);

        if ($invoice->status === 'paid') {
            abort(409, 'This invoice is already fully paid.');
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

        $this->audit(
            'finance.payment_submitted',
            $payment,
            "Payment of {$payment->amount} submitted via API for invoice {$invoice->invoice_number}"
        );

        return response()->json([
            'message' => 'Payment recorded as pending. A finance officer must verify it before the invoice balance changes.',
            'data' => new PaymentResource($payment->load(['invoice', 'student'])),
        ], 201);
    }

    public function verifyPayment(Request $request, Payment $payment, FinanceService $finance): JsonResponse
    {
        $this->ensureTenant($payment);

        $payment = $finance->verifyPayment($payment, $request->user());

        $this->audit('finance.payment_verified', $payment, "Payment {$payment->receipt_number} verified via API");

        return response()->json([
            'message' => 'Payment verified and the invoice balance updated.',
            'data' => new PaymentResource($payment),
        ]);
    }

    public function rejectPayment(Request $request, Payment $payment, FinanceService $finance): JsonResponse
    {
        $this->ensureTenant($payment);

        if ($payment->status !== 'pending') {
            throw ValidationException::withMessages(['payment' => 'Only pending payments can be rejected.']);
        }

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ]);

        $payment = $finance->rejectPayment($payment, $request->user(), $data['rejection_reason']);

        $this->audit('finance.payment_rejected', $payment, "Payment rejected via API: {$data['rejection_reason']}");

        return response()->json([
            'message' => 'Payment rejected. The student or guardian can submit a corrected reference.',
            'data' => new PaymentResource($payment),
        ]);
    }

    public function releaseReference(Payment $payment, FinanceService $finance): JsonResponse
    {
        $this->ensureTenant($payment);

        if ($payment->status !== 'rejected') {
            throw ValidationException::withMessages([
                'payment' => 'Only rejected payments can have their provider transaction reference released.',
            ]);
        }

        $reference = $payment->provider_transaction_id;

        if (blank($reference)) {
            throw ValidationException::withMessages([
                'payment' => 'This payment has no provider transaction reference to release.',
            ]);
        }

        $finance->releasePaymentReference($payment);

        $this->audit(
            'finance.payment_reference_released',
            $payment,
            "Provider transaction reference released on rejected payment #{$payment->id}: {$reference}",
            ['provider_transaction_id' => $reference],
            ['provider_transaction_id' => null],
        );

        return response()->json([
            'message' => 'Provider transaction reference released.',
            'data' => new PaymentResource($payment->fresh(['invoice', 'student', 'verifier'])),
        ]);
    }
}
