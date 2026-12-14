<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class NpwpRule implements Rule
{
    public function passes($attribute, $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        return preg_match('/\A[0-9]{15,16}\z/', $value) === 1;
    }

    public function message(): array
    {
        return ['Atribut :attribute harus berupa 15-16 digit angka.'];
    }
}
