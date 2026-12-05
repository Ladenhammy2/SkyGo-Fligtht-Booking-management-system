<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAirlineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $airline = $this->route('airline');

        return [
            'iata_code' => ['sometimes', 'alpha', 'size:2', Rule::unique('airlines', 'iata_code')->ignore($airline)],
            'icao_code' => ['nullable', 'alpha', 'size:3', Rule::unique('airlines', 'icao_code')->ignore($airline)],
            'name' => ['sometimes', 'string', 'max:160'],
            'logo_media_id' => ['nullable', Rule::exists('media_files', 'id')],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
