<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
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
            'order_number' => $this->order_number,
            'status' => $this->status,
            'subtotal' => $this->subtotal,
            'tax_amount' => $this->tax_amount,
            'total' => $this->total,
            'total_formatted' => $this->total ? 'Rp '.number_format($this->total, 0, ',', '.') : null,
            'tax_name_snapshot' => $this->tax_name_snapshot,
            'tax_rate_snapshot' => $this->tax_rate_snapshot,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
