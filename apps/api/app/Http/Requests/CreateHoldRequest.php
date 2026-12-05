<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateHoldRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.flight_inventory_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:50'],
            'seat_ids' => ['sometimes', 'array'],
            'seat_ids.*' => ['integer'],
            'reference' => ['sometimes', 'string', 'max:64'],
            'ttl_minutes' => ['sometimes', 'integer', 'min:1', 'max:1440'],
        ];
    }
}
