<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFlightStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['delayed', 'boarding', 'departed', 'arrived', 'cancelled'])],
            'reason' => ['nullable', 'string', 'max:255'],
            'delay_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ];
    }
}
