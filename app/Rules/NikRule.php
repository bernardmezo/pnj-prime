<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class NikRule implements Rule
{
    public function passes($attribute, $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        // NIK must be exactly 16 numeric digits
        $clean = preg_replace('/\D/', '', $value);

        return strlen($clean) === 16 && ctype_digit($clean);
    }

    public function message(): array
    {
        return ['Atribut :attribute harus berupa 16 digit angka.'];
    }
}
