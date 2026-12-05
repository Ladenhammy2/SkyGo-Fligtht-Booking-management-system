<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSeatMapSeatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'seats' => ['present', 'array', 'max:2000'],
            'seats.*.row_number' => ['required', 'integer', 'min:1', 'max:99'],
            'seats.*.column_index' => ['required', 'integer', 'min:1', 'max:20'],
            'seats.*.seat_letter' => ['nullable', 'string', 'size:1', 'regex:/^[A-Za-z]$/'],
            'seats.*.kind' => ['required', Rule::in(['seat', 'aisle', 'block'])],
            'seats.*.cabin' => ['nullable', Rule::in(['first', 'business', 'premium_economy', 'economy'])],
            'seats.*.seat_type' => ['nullable', Rule::in(['regular', 'preferred', 'extra_legroom', 'premium_twin', 'premium'])],
            'seats.*.is_exit' => ['sometimes', 'boolean'],
            'seats.*.is_accessible' => ['sometimes', 'boolean'],
            'seats.*.is_bassinet' => ['sometimes', 'boolean'],
            'seats.*.is_unavailable' => ['sometimes', 'boolean'],
            'seats.*.block_label' => ['nullable', 'string', 'max:8'],
        ];
    }
}
