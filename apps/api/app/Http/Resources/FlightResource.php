<?php

namespace App\Http\Resources;

use App\Models\Flight;
use Illuminate\Http\Request;

/** @mixin Flight */
class FlightResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'route_id' => $this->route_id,
            'route' => new RouteResource($this->whenLoaded('route')),
            'schedule_id' => $this->schedule_id,
            'flight_number' => $this->flight_number,
            'flight_date' => $this->flight_date->toDateString(),
            'dep_at_utc' => $this->dep_at_utc->toISOString(),
            'arr_at_utc' => $this->arr_at_utc->toISOString(),
            'est_dep_at_utc' => $this->est_dep_at_utc?->toISOString(),
            'est_arr_at_utc' => $this->est_arr_at_utc?->toISOString(),
            'dep_terminal' => $this->dep_terminal,
            'dep_gate' => $this->dep_gate,
            'arr_terminal' => $this->arr_terminal,
            'arr_gate' => $this->arr_gate,
            'aircraft_type_id' => $this->aircraft_type_id,
            'aircraft_type' => new AircraftTypeResource($this->whenLoaded('aircraftType')),
            'aircraft_id' => $this->aircraft_id,
            'aircraft' => new AircraftResource($this->whenLoaded('aircraft')),
            'seat_map_template_id' => $this->seat_map_template_id,
            'status' => $this->status->value,
            'published_at' => $this->published_at?->toISOString(),
            'is_manual' => $this->is_manual,
            'notes' => $this->notes,
            'inventory' => FlightInventoryResource::collection($this->whenLoaded('inventory')),
            'status_events' => FlightStatusEventResource::collection($this->whenLoaded('statusEvents')),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
