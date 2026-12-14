<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class IndonesianPhone implements Rule
{
    public function passes($attribute, $value): bool
    {
        return is_string($value) && preg_match("/\A[0-9]{13,15}\z/", $value) === 1;
    }

    public function message(): string
    {
        return 'Nomor telepon harus terdiri dari 13 sampai 15 digit tanpa tanda atau spasi.';
    }
}
