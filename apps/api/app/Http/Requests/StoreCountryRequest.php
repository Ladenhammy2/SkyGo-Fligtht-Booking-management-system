<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCountryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'iso2' => ['required', 'alpha', 'size:2', Rule::unique('countries', 'iso2')],
            'iso3' => ['required', 'alpha', 'size:3', Rule::unique('countries', 'iso3')],
            'name' => ['required', 'string', 'max:120'],
            'phone_code' => ['nullable', 'string', 'max:8'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
