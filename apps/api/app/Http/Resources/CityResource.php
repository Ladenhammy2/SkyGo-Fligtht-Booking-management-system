<?php

namespace App\Http\Resources;

use App\Models\City;
use Illuminate\Http\Request;

/** @mixin City */
class CityResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'country_id' => $this->country_id,
            'country' => new CountryResource($this->whenLoaded('country')),
            'name' => $this->name,
            'timezone' => $this->timezone,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
