<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;

class PasswordDifferentFromCurrent implements ValidationRule
{
    public function __construct(private string $currentPasswordHash) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && Hash::check($value, $this->currentPasswordHash)) {
            $fail('Kata sandi baru harus berbeda dari kata sandi sebelumnya.');
        }
    }
}
