<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRouteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'origin_airport_id' => ['sometimes', Rule::exists('airports', 'id')],
            'destination_airport_id' => ['sometimes', Rule::exists('airports', 'id')],
            'airline_id' => ['nullable', Rule::exists('airlines', 'id')],
            'distance_nm' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
