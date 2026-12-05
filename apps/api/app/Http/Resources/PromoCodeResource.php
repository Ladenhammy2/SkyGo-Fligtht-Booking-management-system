<?php

namespace App\Http\Resources;

use App\Models\PromoCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PromoCode */
class PromoCodeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'discount_id' => $this->discount_id,
            'discount' => new DiscountResource($this->whenLoaded('discount')),
            'valid_from' => $this->valid_from->toDateString(),
            'valid_to' => $this->valid_to->toDateString(),
            'max_uses' => $this->max_uses,
            'uses' => $this->uses,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
