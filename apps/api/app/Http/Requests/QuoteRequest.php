<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'flight_ids' => ['required', 'array', 'min:1', 'max:2'],
            'flight_ids.*' => ['integer', 'distinct', Rule::exists('flights', 'id')],
            'pax' => ['required', 'array'],
            'pax.ADT' => ['required', 'integer', 'min:1', 'max:9'],
            'pax.CHD' => ['sometimes', 'integer', 'min:0', 'max:8'],
            'pax.INF' => ['sometimes', 'integer', 'min:0', 'max:8'],
            'booking_class_id' => ['nullable', 'integer', Rule::exists('booking_classes', 'id')],
            'promo_code' => ['nullable', 'string', 'max:40'],
        ];
    }
}
