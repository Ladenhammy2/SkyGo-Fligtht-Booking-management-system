<?php

namespace App\Http\Resources;

use App\Models\FlightInventory;
use Illuminate\Http\Request;

/** @mixin FlightInventory */
class FlightInventoryResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cabin' => $this->cabin->value,
            'capacity' => $this->capacity,
            'sold' => $this->sold,
            'held' => $this->held,
            'available' => $this->available,
        ];
    }
}
