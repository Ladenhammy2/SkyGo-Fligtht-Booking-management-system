<?php

namespace App\Http\Resources;

use App\Models\StaffInvite;
use Illuminate\Http\Request;

/** @mixin StaffInvite */
class StaffInviteResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'name' => $this->name,
            'role' => $this->role,
            'branch_id' => $this->branch_id,
            'invited_by' => $this->invited_by,
            'status' => $this->accepted_at !== null ? 'accepted'
                : ($this->expires_at?->isPast() ? 'expired' : 'pending'),
            'expires_at' => $this->expires_at?->toISOString(),
            'accepted_at' => $this->accepted_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
