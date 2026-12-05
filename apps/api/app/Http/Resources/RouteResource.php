<?php

namespace App\Http\Resources;

use App\Models\Route;
use Illuminate\Http\Request;

/** @mixin Route */
class RouteResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'origin_airport_id' => $this->origin_airport_id,
            'origin' => new AirportResource($this->whenLoaded('origin')),
            'destination_airport_id' => $this->destination_airport_id,
            'destination' => new AirportResource($this->whenLoaded('destination')),
            'airline_id' => $this->airline_id,
            'airline' => new AirlineResource($this->whenLoaded('airline')),
            'distance_nm' => $this->distance_nm,
            'status' => $this->status,
            'notes' => $this->notes,
            'schedules_count' => $this->whenCounted('schedules'),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
