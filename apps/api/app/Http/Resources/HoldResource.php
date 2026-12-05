<?php

namespace App\Http\Resources;

use App\Models\Hold;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Hold */
class HoldResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'flight_id' => $this->flight_id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'expires_at' => $this->expires_at->toISOString(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'flight_inventory_id' => $i->flight_inventory_id,
                'qty' => $i->qty,
            ])->all()),
            'seat_ids' => $this->whenLoaded('seats', fn () => $this->seats->pluck('id')->all()),
            'user_id' => $this->user_id,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
