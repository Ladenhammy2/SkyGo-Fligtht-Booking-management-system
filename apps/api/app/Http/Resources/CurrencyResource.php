<?php

namespace App\Http\Resources;

use App\Models\Currency;
use Illuminate\Http\Request;

/** @mixin Currency */
class CurrencyResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'symbol' => $this->symbol,
            'precision' => $this->precision,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
