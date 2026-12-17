<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RefundController extends Controller
{
    public function index(Request $request): View
    {
        $this->schoolId();

        $query = Refund::query()->with(['payment.student', 'payment.invoice', 'requester', 'approver']);

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        $base = Refund::query();

        $payments = Payment::query()
            ->where('status', 'verified')
            ->with(['student', 'invoice', 'refunds'])
            ->latest()
            ->get()
            ->filter(fn (Payment $payment) => $payment->refundableAmount() > 0)
            ->values();

        return view('finance.refunds.index', [
            'refunds' => $query->latest()->paginate(20)->withQueryString(),
            'payments' => $payments,
            'statuses' => Refund::STATUSES,
            'stats' => [
                'pending' => (clone $base)->where('status', 'pending')->count(),
                'pending_amount' => (float) (clone $base)->where('status', 'pending')->sum('amount'),
                'approved' => (clone $base)->where('status', 'approved')->count(),
                'approved_amount' => (float) (clone $base)->where('status', 'approved')->sum('amount'),
                'rejected' => (clone $base)->where('status', 'rejected')->count(),
            ],
            'canApprove' => $request->user()->hasPermission('finance.refund'),
        ]);
    }

    public function store(Request $request, Payment $payment): RedirectResponse
    {
        $this->ensureTenant($payment);

        if ($payment->status !== 'verified') {
            return back()->with('error', 'Refunds can only be requested against verified payments.');
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $refund = DB::transaction(function () use ($payment, $data, $request) {
            $locked = Payment::withoutGlobalScopes()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $remaining = $locked->refundableAmount();

            if ($remaining <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'This payment has no refundable balance left.',
                ]);
            }

            if ((float) $data['amount'] > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => 'The refund cannot exceed the remaining refundable amount of '.number_format($remaining, 2).' ETB.',
                ]);
            }

            return Refund::query()->create([
                'school_id' => $locked->school_id,
                'payment_id' => $locked->id,
                'amount' => $data['amount'],
                'reason' => $data['reason'],
                'status' => 'pending',
                'requested_by' => $request->user()->id,
            ]);
        });

        $this->audit('finance.refund_requested', $refund, "Refund of {$refund->amount} requested for payment #{$payment->id}");

        return redirect()->route('finance.refunds.index')
            ->with('success', 'Refund request recorded as pending. A finance officer with refund permission must approve or reject it.');
    }

    public function approve(Request $request, Refund $refund): RedirectResponse
    {
        $this->ensureTenant($refund);

        if (! $refund->isPending()) {
            return back()->with('error', 'Only pending refund requests can be approved.');
        }

        $refund->update([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        $this->audit('finance.refund_approved', $refund, "Refund of {$refund->amount} approved as an administrative record");

        return back()->with('success', 'Refund approved as an administrative record. Verified payments and invoice balances are unchanged.');
    }

    public function reject(Request $request, Refund $refund): RedirectResponse
    {
        $this->ensureTenant($refund);

        if (! $refund->isPending()) {
            return back()->with('error', 'Only pending refund requests can be rejected.');
        }

        $refund->update([
            'status' => 'rejected',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        $this->audit('finance.refund_rejected', $refund, "Refund of {$refund->amount} rejected");

        return back()->with('success', 'Refund request rejected.');
    }
}
