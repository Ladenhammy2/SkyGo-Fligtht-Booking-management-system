<?php

namespace App\Http\Resources;

use App\Models\Airline;
use Illuminate\Http\Request;

/** @mixin Airline */
class AirlineResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'iata_code' => $this->iata_code,
            'icao_code' => $this->icao_code,
            'name' => $this->name,
            'logo_media_id' => $this->logo_media_id,
            'logo' => new MediaFileResource($this->whenLoaded('logo')),
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
