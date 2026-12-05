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
            'status' => $this->status,
            'prices' => $this->whenLoaded('prices', fn () => $this->prices->map(fn ($p) => [
                'id' => $p->id,
                'route_id' => $p->route_id,
                'seat_type' => $p->seat_type,
                'currency_code' => $p->currency_code,
                'amount_minor' => $p->amount_minor,
            ])->all()),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
