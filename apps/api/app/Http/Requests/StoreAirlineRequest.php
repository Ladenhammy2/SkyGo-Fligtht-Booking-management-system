<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAirlineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'iata_code' => ['required', 'alpha', 'size:2', Rule::unique('airlines', 'iata_code')],
            'icao_code' => ['nullable', 'alpha', 'size:3', Rule::unique('airlines', 'icao_code')],
            'name' => ['required', 'string', 'max:160'],
            'logo_media_id' => ['nullable', Rule::exists('media_files', 'id')],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
