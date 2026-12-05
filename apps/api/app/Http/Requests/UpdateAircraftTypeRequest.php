<?php

namespace App\Http\Requests;

use App\Models\AircraftType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAircraftTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $bound = $this->route('aircraft_type');
        $type = $bound instanceof AircraftType ? $bound : null;

        return [
            'iata_code' => ['sometimes', 'alpha_num', 'max:3',
                Rule::unique('aircraft_types', 'iata_code')->ignore($type?->id)],
            'icao_code' => ['nullable', 'alpha_num', 'max:4',
                Rule::unique('aircraft_types', 'icao_code')->ignore($type?->id)],
            'manufacturer' => ['sometimes', 'string', 'max:80'],
            'name' => ['sometimes', 'string', 'max:120'],
            'typical_seats' => ['nullable', 'integer', 'min:1', 'max:900'],
            'mtow_kg' => ['nullable', 'integer', 'min:0'],
            'range_km' => ['nullable', 'integer', 'min:0'],
            'cruise_speed_kmh' => ['nullable', 'integer', 'min:0', 'max:2000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
