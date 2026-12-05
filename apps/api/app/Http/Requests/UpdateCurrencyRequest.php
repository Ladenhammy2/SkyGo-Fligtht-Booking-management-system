<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCurrencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $currency = $this->route('currency');

        return [
            'code' => ['sometimes', 'alpha', 'size:3', Rule::unique('currencies', 'code')->ignore($currency)],
            'name' => ['sometimes', 'string', 'max:120'],
            'symbol' => ['nullable', 'string', 'max:8'],
            'precision' => ['sometimes', 'integer', 'min:0', 'max:4'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
