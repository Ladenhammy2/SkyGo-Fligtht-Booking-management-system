<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAirportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'city_id' => ['nullable', Rule::exists('cities', 'id')],
            'municipality' => ['nullable', 'string', 'max:120'],
            'iata_code' => ['required', 'alpha', 'size:3', Rule::unique('airports', 'iata_code')],
            'icao_code' => ['nullable', 'alpha', 'size:4', Rule::unique('airports', 'icao_code')],
            'name' => ['required', 'string', 'max:160'],
            'timezone' => ['nullable', 'string', 'max:64', 'timezone:all'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'elevation_ft' => ['nullable', 'integer', 'min:-1500', 'max:16000'],
            'terminals' => ['nullable', 'integer', 'min:0', 'max:20'],
            'gates' => ['nullable', 'array'],
            'gates.*' => ['string', 'max:10'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
