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

        // NPWP after cleaning . and - must be 15-16 digits
        $clean = preg_replace('/[\.\-]/', '', $value);

        return strlen($clean) >= 15 && strlen($clean) <= 16 && ctype_digit($clean);
    }

    public function message(): array
    {
        return ['Atribut :attribute harus berupa 15-16 digit angka (setelah titik atau hubung dihapus).'];
    }
}
