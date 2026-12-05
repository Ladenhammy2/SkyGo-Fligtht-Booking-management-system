<?php

namespace App\Http\Resources;

use App\Models\PaymentException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PaymentException */
class PaymentExceptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'hold_id' => $this->hold_id,
            'flight_id' => $this->flight_id,
            'type' => $this->type,
            'payload' => $this->payload,
            'status' => $this->status->value,
            'resolved_by' => $this->resolved_by,
            'resolved_at' => $this->resolved_at?->toISOString(),
            'resolution' => $this->resolution,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
