<?php

namespace App\Rules;

use App\Models\Payment;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniquePaymentReference implements ValidationRule
{
    public function __construct(
        private readonly int $schoolId,
        private readonly ?string $method,
    ) {}

    /**
     * A provider transaction id may only be recorded once per school and payment method.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '' || $this->method === null || $this->method === '') {
            return;
        }

        $exists = Payment::withoutGlobalScopes()
            ->where('school_id', $this->schoolId)
            ->where('method', $this->method)
            ->where('provider_transaction_id', $value)
            ->exists();

        if ($exists) {
            $fail('This transaction ID has already been submitted for this school and payment method. Each provider transaction can only be recorded once.');
        }
    }
}
