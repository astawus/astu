<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use App\Models\Payment;
use App\Rules\UniquePaymentReference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PortalPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $invoice = $this->route('invoice');
        $balance = $invoice instanceof Invoice ? (float) $invoice->balance : 0;
        $method = $this->input('method');

        return [
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$balance],
            'method' => ['required', Rule::in(Payment::METHODS)],
            'provider_transaction_id' => [
                'nullable',
                'string',
                'max:120',
                new UniquePaymentReference(
                    $invoice instanceof Invoice ? (int) $invoice->school_id : 0,
                    is_string($method) ? $method : null,
                ),
            ],
            'reference' => ['nullable', 'string', 'max:120'],
            'payer_phone' => ['nullable', 'string', 'max:30'],
            'paid_at' => ['nullable', 'date', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.max' => 'The payment cannot exceed the outstanding balance on this invoice.',
        ];
    }
}
