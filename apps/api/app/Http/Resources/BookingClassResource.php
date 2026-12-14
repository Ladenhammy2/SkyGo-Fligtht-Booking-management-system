<?php

namespace App\Http\Resources;

use App\Models\BookingClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BookingClass */
class BookingClassResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'cabin' => $this->cabin->value,
            'sort_order' => $this->sort_order,
            'is_primary' => $this->is_primary,
            'rules' => $this->rules,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
