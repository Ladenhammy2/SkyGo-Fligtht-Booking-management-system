<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Public flight search. Pax rules (AI_CONTEXT glossary): ADT ≥1 when
 * anyone travels, INF ≤1 per adult, total pax ≤9.
 */
class SearchRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'origin' => ['required', 'string', 'size:3'],
            'destination' => ['required', 'string', 'size:3', 'different:origin'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'return_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'pax' => ['nullable', 'array'],
            'pax.ADT' => ['nullable', 'integer', 'min:0', 'max:9'],
            'pax.CHD' => ['nullable', 'integer', 'min:0', 'max:9'],
            'pax.INF' => ['nullable', 'integer', 'min:0', 'max:9', 'lte:pax.ADT'],
            'cabin' => ['nullable', 'string', 'in:economy,premium_economy,business,first'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $pax = $this->input('pax', []);
            $adt = (int) ($pax['ADT'] ?? 1);
            $total = $adt + (int) ($pax['CHD'] ?? 0) + (int) ($pax['INF'] ?? 0);
            if ($total > 9) {
                $v->errors()->add('pax', 'At most 9 passengers per search.');
            }
            if ($adt < 1 && $total > 0) {
                $v->errors()->add('pax.ADT', 'At least one adult is required.');
            }
        });
    }
}
