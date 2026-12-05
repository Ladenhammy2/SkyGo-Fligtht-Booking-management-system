<?php

namespace App\Http\Requests;

use App\Models\City;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $city = $this->route('city');
        $countryId = $this->integer('country_id') ?: ($city instanceof City ? $city->country_id : null);

        return [
            'country_id' => ['sometimes', Rule::exists('countries', 'id')],
            'name' => ['sometimes', 'string', 'max:120',
                Rule::unique('cities', 'name')
                    ->where('country_id', $countryId)
                    ->ignore($city),
            ],
            'timezone' => ['nullable', 'string', 'max:64', 'timezone:all'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
