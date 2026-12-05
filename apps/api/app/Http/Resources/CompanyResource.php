<?php

namespace App\Http\Resources;

use App\Models\Company;
use Illuminate\Http\Request;

/** @mixin Company */
class CompanyResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'status' => $this->status,
            'branches_count' => $this->whenCounted('branches'),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
