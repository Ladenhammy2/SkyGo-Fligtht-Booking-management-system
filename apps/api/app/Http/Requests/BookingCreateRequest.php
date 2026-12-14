<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookingCreateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'flights' => ['required', 'array', 'min:1', 'max:5'],
            'flights.*' => ['integer', 'distinct'],
            'classes' => ['required', 'array', 'min:1', 'max:5'],
            'classes.*' => ['integer', Rule::exists('booking_classes', 'id')],
            'pax' => ['required', 'array'],
            'pax.ADT' => ['required', 'integer', 'min:1', 'max:9'],
            'pax.CHD' => ['nullable', 'integer', 'min:0', 'max:9'],
            'pax.INF' => ['nullable', 'integer', 'min:0', 'max:9', 'lte:pax.ADT'],
            'contact_email' => ['required', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'reference' => ['nullable', 'string', 'max:64'],
        ];
    }
}
