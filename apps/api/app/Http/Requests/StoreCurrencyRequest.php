<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCurrencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'alpha', 'size:3', Rule::unique('currencies', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'symbol' => ['nullable', 'string', 'max:8'],
            'precision' => ['required', 'integer', 'min:0', 'max:4'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
