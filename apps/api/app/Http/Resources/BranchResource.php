<?php

namespace App\Http\Resources;

use App\Models\Branch;
use Illuminate\Http\Request;

/** @mixin Branch */
class BranchResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'code' => $this->code,
            'name' => $this->name,
            'type' => $this->type->value,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
