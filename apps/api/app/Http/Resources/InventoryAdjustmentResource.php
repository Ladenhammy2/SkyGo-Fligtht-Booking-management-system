<?php

namespace App\Http\Resources;

use App\Models\InventoryAdjustment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InventoryAdjustment */
class InventoryAdjustmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'flight_inventory_id' => $this->flight_inventory_id,
            'delta' => $this->delta,
            'authorized_before' => $this->authorized_before,
            'authorized_after' => $this->authorized_after,
            'overbooking_allowed' => $this->overbooking_allowed,
            'reason' => $this->reason,
            'user' => $this->whenLoaded('user', fn () => $this->user?->name),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
