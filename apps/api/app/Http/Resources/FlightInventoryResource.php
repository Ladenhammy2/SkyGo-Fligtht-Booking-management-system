<?php

namespace App\Http\Resources;

use App\Models\FlightInventory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FlightInventory */
class FlightInventoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'flight_id' => $this->flight_id,
            'booking_class_id' => $this->booking_class_id,
            'booking_class' => new BookingClassResource($this->whenLoaded('bookingClass')),
            'cabin' => $this->cabin->value,
            'authorized' => $this->authorized,
            'sold' => $this->sold,
            'held' => $this->held,
            'available' => $this->available,
            'version' => $this->version,
            'overbooking_allowed' => $this->overbooking_allowed,
        ];
    }
}
