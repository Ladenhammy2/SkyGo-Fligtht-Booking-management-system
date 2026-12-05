<?php

namespace App\Http\Resources;

use App\Models\TaxRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TaxRule */
class TaxRuleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'scope' => $this->scope->value,
            'type' => $this->type->value,
            'amount_minor' => $this->amount_minor,
            'rate_bp' => $this->rate_bp,
            'currency_code' => $this->currency_code,
            'sort_order' => $this->sort_order,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
