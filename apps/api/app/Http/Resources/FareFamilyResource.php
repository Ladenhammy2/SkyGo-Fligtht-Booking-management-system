<?php

namespace App\Http\Resources;

use App\Models\FareFamily;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FareFamily */
class FareFamilyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'cabin' => $this->cabin->value,
            'booking_class_id' => $this->booking_class_id,
            'booking_class' => new BookingClassResource($this->whenLoaded('bookingClass')),
            'rules' => $this->rules,
            'sort_order' => $this->sort_order,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
