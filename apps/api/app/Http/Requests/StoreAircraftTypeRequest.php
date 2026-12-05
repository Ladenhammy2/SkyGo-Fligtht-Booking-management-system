<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAircraftTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'iata_code' => ['required', 'alpha_num', 'max:3', Rule::unique('aircraft_types', 'iata_code')],
            'icao_code' => ['nullable', 'alpha_num', 'max:4', Rule::unique('aircraft_types', 'icao_code')],
            'manufacturer' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:120'],
            'typical_seats' => ['nullable', 'integer', 'min:1', 'max:900'],
            'mtow_kg' => ['nullable', 'integer', 'min:0'],
            'range_km' => ['nullable', 'integer', 'min:0'],
            'cruise_speed_kmh' => ['nullable', 'integer', 'min:0', 'max:2000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
