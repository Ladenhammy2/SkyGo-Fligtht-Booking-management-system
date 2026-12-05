<?php

namespace App\Http\Resources;

use App\Models\AircraftType;
use Illuminate\Http\Request;

/** @mixin AircraftType */
class AircraftTypeResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'iata_code' => $this->iata_code,
            'icao_code' => $this->icao_code,
            'manufacturer' => $this->manufacturer,
            'name' => $this->name,
            'typical_seats' => $this->typical_seats,
            'mtow_kg' => $this->mtow_kg,
            'range_km' => $this->range_km,
            'cruise_speed_kmh' => $this->cruise_speed_kmh,
            'status' => $this->status,
            'aircraft_count' => $this->whenCounted('aircraft'),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
