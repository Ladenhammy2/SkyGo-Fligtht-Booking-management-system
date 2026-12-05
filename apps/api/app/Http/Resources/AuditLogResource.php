<?php

namespace App\Http\Resources;

use App\Models\AuditLog;
use Illuminate\Http\Request;

/** @mixin AuditLog */
class AuditLogResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'auditable_type' => $this->auditable_type,
            'auditable_id' => $this->auditable_id,
            'user' => $this->whenLoaded('user'),
            'user_id' => $this->user_id,
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'ip' => $this->ip,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
