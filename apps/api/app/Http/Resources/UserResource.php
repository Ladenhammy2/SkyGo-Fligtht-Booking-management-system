<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;

/** @mixin User */
class UserResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'locale' => $this->locale,
            'phone' => $this->phone,
            'notification_prefs' => $this->notification_prefs,
            'company_id' => $this->company_id,
            'branch_id' => $this->branch_id,
            'two_factor_enabled' => $this->two_factor_secret !== null,
            'roles' => $this->getRoleNames(),
            'permissions' => $this->getAllPermissions()->pluck('name'),
            'last_login_at' => $this->last_login_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
