<?php

namespace App\Http\Resources;

use App\Domain\Fleet\Enums\SeatKind;
use App\Models\SeatMapTemplate;
use Illuminate\Http\Request;

/** @mixin SeatMapTemplate */
class SeatMapTemplateResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $seatsLoaded = $this->resource->relationLoaded('seats');

        return [
            'id' => $this->id,
            'aircraft_type_id' => $this->aircraft_type_id,
            'aircraft_type' => new AircraftTypeResource($this->whenLoaded('aircraftType')),
            'name' => $this->name,
            'version' => $this->version,
            'status' => $this->status->value,
            'in_use' => $this->isInUse(),
            'seat_count' => $this->whenCounted('seats'),
            'cabin_totals' => $this->when(
                $seatsLoaded,
                fn () => $this->seats->where('kind', SeatKind::Seat)
                    ->groupBy(fn ($s) => $s->cabin->value ?? 'unknown')->map->count(),
            ),
            'rows' => $this->when($seatsLoaded, fn () => $this->seats->max('row_number')),
            'columns' => $this->when($seatsLoaded, fn () => $this->seats->max('column_index')),
            'seats' => SeatMapSeatResource::collection($this->whenLoaded('seats')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
