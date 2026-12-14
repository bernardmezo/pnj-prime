<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\IndonesianPhone;
use Illuminate\Foundation\Http\FormRequest;

class StorePengelolaApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'unit_name' => 'required|string|max:100',
            'pic_name' => 'required|string|max:100',
            'pic_phone' => ['required', 'string', new IndonesianPhone],
            'sk_document' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ];
    }
}
