<?php

namespace App\Http\Resources;

use App\Models\Country;
use Illuminate\Http\Request;

/** @mixin Country */
class CountryResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'iso2' => $this->iso2,
            'iso3' => $this->iso3,
            'name' => $this->name,
            'phone_code' => $this->phone_code,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
