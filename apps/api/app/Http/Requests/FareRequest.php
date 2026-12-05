<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FareRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'route_id' => ['required', 'integer', Rule::exists('routes', 'id')],
            'fare_family_id' => ['required', 'integer', Rule::exists('fare_families', 'id')],
            'booking_class_id' => ['required', 'integer', Rule::exists('booking_classes', 'id')],
            'pax_type' => ['required', Rule::in(['ADT', 'CHD', 'INF'])],
            'trip_type' => ['required', Rule::in(['one_way', 'round_trip'])],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'amount_minor' => ['required', 'integer', 'min:0'],
            'travel_from' => ['required', 'date'],
            'travel_to' => ['required', 'date', 'after_or_equal:travel_from'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
