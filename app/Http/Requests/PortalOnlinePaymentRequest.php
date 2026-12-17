<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;

class PortalOnlinePaymentRequest extends FormRequest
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

        return [
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$balance],
            'payer_phone' => ['nullable', 'string', 'max:30'],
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
