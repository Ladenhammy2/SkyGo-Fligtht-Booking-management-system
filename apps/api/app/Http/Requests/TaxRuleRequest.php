<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaxRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'alpha_dash'],
            'name' => ['required', 'string', 'max:120'],
            'scope' => ['required', Rule::in(['per_booking', 'per_pax', 'per_segment'])],
            'type' => ['required', Rule::in(['fixed', 'percent'])],
            'amount_minor' => ['required_if:type,fixed', 'nullable', 'integer', 'min:0'],
            'rate_bp' => ['required_if:type,percent', 'nullable', 'integer', 'min:1', 'max:10000'],
            'currency_code' => ['nullable', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
