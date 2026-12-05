<?php

namespace App\Http\Resources;

use App\Models\PriceQuote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PriceQuote */
class PriceQuoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'currency_code' => $this->currency_code,
            'base_minor' => $this->base_minor,
            'taxes_minor' => $this->taxes_minor,
            'discount_minor' => $this->discount_minor,
            'total_minor' => $this->total_minor,
            'pax' => $this->pax,
            'legs' => $this->legs,
            'lines' => $this->lines,
            'promo_code_id' => $this->promo_code_id,
            'expires_at' => $this->expires_at->toISOString(),
            'expired' => $this->isExpired(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
