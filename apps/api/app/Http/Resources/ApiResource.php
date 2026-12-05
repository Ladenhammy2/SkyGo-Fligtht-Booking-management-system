<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base API resource — all module resources extend this.
 * Success payloads stay wrapped in `data`; error payloads use the envelope
 * from bootstrap/app.php. `meta` carries the request id for correlation.
 */
abstract class ApiResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function with(Request $request): array
    {
        return [
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ];
    }
}
