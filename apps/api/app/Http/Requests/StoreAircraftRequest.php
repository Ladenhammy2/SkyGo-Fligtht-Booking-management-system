<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAircraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'registration' => ['required', 'string', 'max:12',
                'regex:/^[A-Z0-9\-]{3,12}$/i', Rule::unique('aircraft', 'registration')],
            'name' => ['nullable', 'string', 'max:120'],
            'operator' => ['nullable', 'string', 'max:120'],
            'aircraft_type_id' => ['required', Rule::exists('aircraft_types', 'id')],
            'seat_map_template_id' => ['nullable', Rule::exists('seat_map_templates', 'id')],
            'base_airport_id' => ['nullable', Rule::exists('airports', 'id')],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')],
            'status' => ['sometimes', Rule::in(['active', 'maintenance', 'stored'])],
            'serial_number' => ['nullable', 'string', 'max:40'],
            'manufacture_year' => ['nullable', 'integer', 'min:1950', 'max:'.(date('Y') + 2)],
            'flight_hours_total' => ['nullable', 'integer', 'min:0'],
            'flight_cycles_total' => ['nullable', 'integer', 'min:0'],
            'maintenance_notes' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
