<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Pengajuan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Pengajuan
 */
class PengajuanResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'tipe' => $this->tipe,
            'status' => $this->status,
            'total' => $this->total,
            'total_formatted' => $this->total ? 'Rp '.number_format((int) $this->total, 0, ',', '.') : null,
            'tanggal' => $this->tanggal?->format('Y-m-d'),
            'jam_mulai' => $this->jam_mulai,
            'jam_selesai' => $this->jam_selesai,
            'rental_start' => $this->rental_start?->format('Y-m-d'),
            'rental_end' => $this->rental_end?->format('Y-m-d'),
            'peserta' => $this->peserta,
            'catatan' => $this->catatan,
            'keperluan' => $this->keperluan,
            'kebutuhan_detail' => $this->kebutuhan_detail,
            'metode_pengambilan' => $this->metode_pengambilan,
            'product' => new ProductResource($this->whenLoaded('product')),
            'buyer' => new UserResource($this->whenLoaded('buyer')),
            'order' => new OrderResource($this->whenLoaded('order')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
