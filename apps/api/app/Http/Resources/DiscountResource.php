<?php

namespace App\Http\Resources;

use App\Models\Discount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Discount */
class DiscountResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'type' => $this->type->value,
            'amount_minor' => $this->amount_minor,
            'rate_bp' => $this->rate_bp,
            'currency_code' => $this->currency_code,
            'applies_to' => $this->applies_to->value,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
