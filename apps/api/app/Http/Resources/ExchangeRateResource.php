<?php

namespace App\Http\Resources;

use App\Models\ExchangeRate;
use Illuminate\Http\Request;

/** @mixin ExchangeRate */
class ExchangeRateResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'base_code' => $this->base_code,
            'quote_code' => $this->quote_code,
            'rate' => $this->rate,
            'effective_from' => $this->effective_from->toISOString(),
            'effective_to' => $this->effective_to?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
