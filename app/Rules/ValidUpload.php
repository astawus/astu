<?php

namespace App\Rules;

use App\Services\UploadService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidUpload implements ValidationRule
{
    public function __construct(protected string $profile) {}

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $error = app(UploadService::class)->check($value, $this->profile);

        if ($error !== null) {
            $fail($error);
        }
    }
}
