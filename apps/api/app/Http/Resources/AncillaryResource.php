<?php

namespace App\Http\Resources;

use App\Models\Ancillary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Ancillary */
class AncillaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'category' => $this->category->value,
            'per' => $this->per->value,
            'status' => $this->status,
            'max_per_booking' => $this->max_per_booking,
            'max_per_pax' => $this->max_per_pax,
            'max_per_segment' => $this->max_per_segment,
            'window_open_hours' => $this->window_open_hours,
            'window_close_hours' => $this->window_close_hours,
            'priced' => $this->priced,
            'refundable' => $this->refundable,
            'void_hours' => $this->void_hours,
            'description' => $this->description,
            'prices' => $this->whenLoaded('prices', fn () => $this->prices->map(fn ($p) => [
                'id' => $p->id,
                'route_id' => $p->route_id,
                'seat_type' => $p->seat_type,
                'booking_class_id' => $p->booking_class_id,
                'currency_code' => $p->currency_code,
                'amount_minor' => $p->amount_minor,
            ])->all()),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
