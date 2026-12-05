<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFlightRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'aircraft_id' => ['nullable', Rule::exists('aircraft', 'id')],
            'aircraft_type_id' => ['sometimes', Rule::exists('aircraft_types', 'id')],
            'dep_terminal' => ['nullable', 'string', 'max:8'],
            'dep_gate' => ['nullable', 'string', 'max:8'],
            'arr_terminal' => ['nullable', 'string', 'max:8'],
            'arr_gate' => ['nullable', 'string', 'max:8'],
            'dep_at_utc' => ['sometimes', 'date'],
            'arr_at_utc' => ['sometimes', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
