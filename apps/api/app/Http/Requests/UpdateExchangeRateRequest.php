<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateExchangeRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'base_code' => ['sometimes', 'alpha', 'size:3', Rule::exists('currencies', 'code')],
            'quote_code' => ['sometimes', 'alpha', 'size:3', 'different:base_code', Rule::exists('currencies', 'code')],
            'rate' => ['sometimes', 'numeric', 'gt:0'],
            'effective_from' => ['sometimes', 'date'],
            'effective_to' => ['nullable', 'date', 'after:effective_from'],
        ];
    }
}
