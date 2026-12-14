<?php

namespace App\Http\Requests\Api;

use App\Rules\NikRule;
use App\Rules\NpwpRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePengajuanApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $catalog = Rule::exists('products', 'id')->where('curation_status', 'approved')->where('is_active', true);
        if (! $this->user()->isCivitasPnj()) {
            $catalog->where('target_audience', 'publik');
        }

        return [
            'tipe' => ['required', 'string', 'in:jasa,ruangan,produk'],
            'product_id' => ['required', 'integer', $catalog],
            'keperluan' => ['nullable', 'string', 'max:2000'],
            'jumlah' => ['nullable', 'string', 'max:100'],
            'tanggal' => ['nullable', 'date', 'after_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'jam_mulai' => ['nullable', 'date_format:H:i'],
            'jam_selesai' => ['nullable', 'date_format:H:i', 'after:jam_mulai'],
            'peserta' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'metode_pengambilan' => ['nullable', 'string', 'max:100'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'opsi' => ['nullable', 'array'],
            'opsi.*.id' => ['required', 'integer'],
            'opsi.*.qty' => ['nullable', 'integer', 'min:1'],
            'rental_start' => ['nullable', 'required_if:tipe,ruangan', 'date', 'after_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'rental_end' => ['nullable', 'required_if:tipe,ruangan', 'date', 'after:rental_start'],
            'renter_data' => ['nullable', 'array'],
            'renter_data.company_name' => ['nullable', 'string', 'max:255'],
            'renter_data.npwp' => ['nullable', 'string', new NpwpRule],
            'renter_data.ktp_number' => ['nullable', 'string', new NikRule],
            'renter_data.contact_person' => ['nullable', 'string', 'max:255'],
            'renter_data.contact_phone' => ['nullable', 'string', 'max:20'],
        ];
    }
}
