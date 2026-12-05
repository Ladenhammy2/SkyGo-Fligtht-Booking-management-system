<?php

namespace App\Http\Resources;

use App\Domain\Fleet\Enums\SeatKind;
use App\Models\Aircraft;
use Illuminate\Http\Request;

/** @mixin Aircraft */
class AircraftResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'registration' => $this->registration,
            'name' => $this->name,
            'operator' => $this->operator,
            'status' => $this->status->value,
            'aircraft_type_id' => $this->aircraft_type_id,
            'aircraft_type' => new AircraftTypeResource($this->whenLoaded('aircraftType')),
            'seat_map_template_id' => $this->seat_map_template_id,
            'seat_map_template' => new SeatMapTemplateResource($this->whenLoaded('seatMapTemplate')),
            'base_airport_id' => $this->base_airport_id,
            'base_airport' => new AirportResource($this->whenLoaded('baseAirport')),
            'branch_id' => $this->branch_id,
            'serial_number' => $this->serial_number,
            'manufacture_year' => $this->manufacture_year,
            'flight_hours_total' => $this->flight_hours_total,
            'flight_cycles_total' => $this->flight_cycles_total,
            'maintenance_notes' => $this->maintenance_notes,
            'cabin_totals' => $this->when(
                $this->resource->relationLoaded('seatMapTemplate')
                    && $this->seatMapTemplate?->relationLoaded('seats'),
                function () {
                    return $this->seatMapTemplate?->seats
                        ->where('kind', SeatKind::Seat)
                        ->groupBy(fn ($s) => $s->cabin->value ?? 'unknown')
                        ->map->count();
                },
            ),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
