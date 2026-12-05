<?php

namespace App\Http\Resources;

use App\Models\Schedule;
use Illuminate\Http\Request;

/** @mixin Schedule */
class ScheduleResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'route_id' => $this->route_id,
            'route' => new RouteResource($this->whenLoaded('route')),
            'flight_number' => $this->flight_number,
            'aircraft_type_id' => $this->aircraft_type_id,
            'aircraft_type' => new AircraftTypeResource($this->whenLoaded('aircraftType')),
            'aircraft_id' => $this->aircraft_id,
            'aircraft' => new AircraftResource($this->whenLoaded('aircraft')),
            'days_of_week' => $this->days_of_week,
            'valid_from' => $this->valid_from->toDateString(),
            'valid_to' => $this->valid_to->toDateString(),
            'dep_time_local' => $this->dep_time_local,
            'arr_time_local' => $this->arr_time_local,
            'arr_day_offset' => $this->arr_day_offset,
            'turnaround_minutes' => $this->turnaround_minutes,
            'status' => $this->status->value,
            'flights_count' => $this->whenCounted('flights'),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
