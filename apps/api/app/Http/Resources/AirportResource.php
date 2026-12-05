<?php

namespace App\Http\Resources;

use App\Models\Airport;
use Illuminate\Http\Request;

/** @mixin Airport */
class AirportResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'iata_code' => $this->iata_code,
            'icao_code' => $this->icao_code,
            'name' => $this->name,
            'municipality' => $this->municipality,
            'city_id' => $this->city_id,
            'city' => new CityResource($this->whenLoaded('city')),
            'timezone' => $this->timezone,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'elevation_ft' => $this->elevation_ft,
            'terminals' => $this->terminals,
            'gates' => $this->gates,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
