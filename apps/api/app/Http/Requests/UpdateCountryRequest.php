<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCountryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $country = $this->route('country');

        return [
            'iso2' => ['sometimes', 'alpha', 'size:2', Rule::unique('countries', 'iso2')->ignore($country)],
            'iso3' => ['sometimes', 'alpha', 'size:3', Rule::unique('countries', 'iso3')->ignore($country)],
            'name' => ['sometimes', 'string', 'max:120'],
            'phone_code' => ['nullable', 'string', 'max:8'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
