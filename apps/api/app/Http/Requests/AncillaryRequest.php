<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AncillaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', 'alpha_dash'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(['seat_fee', 'baggage', 'meal', 'other'])],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'prices' => ['sometimes', 'array'],
            'prices.*.route_id' => ['nullable', 'integer', Rule::exists('routes', 'id')],
            'prices.*.seat_type' => ['nullable', 'string', 'max:30'],
            'prices.*.currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'prices.*.amount_minor' => ['required', 'integer', 'min:0'],
        ];
    }
}
