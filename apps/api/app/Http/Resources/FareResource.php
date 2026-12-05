<?php

namespace App\Http\Resources;

use App\Models\Fare;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Fare */
class FareResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'route_id' => $this->route_id,
            'route' => new RouteResource($this->whenLoaded('route')),
            'fare_family_id' => $this->fare_family_id,
            'fare_family' => new FareFamilyResource($this->whenLoaded('fareFamily')),
            'booking_class_id' => $this->booking_class_id,
            'pax_type' => $this->pax_type->value,
            'trip_type' => $this->trip_type->value,
            'currency_code' => $this->currency_code,
            'amount_minor' => $this->amount_minor,
            'travel_from' => $this->travel_from->toDateString(),
            'travel_to' => $this->travel_to->toDateString(),
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
