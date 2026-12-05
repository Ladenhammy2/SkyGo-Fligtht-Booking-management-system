<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BookingTravellersRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'contact_email' => ['required', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'passengers' => ['required', 'array', 'min:1', 'max:9'],
            'passengers.*.type' => ['required', 'in:ADT,CHD,INF'],
            'passengers.*.title' => ['nullable', 'string', 'max:8'],
            'passengers.*.first_name' => ['required', 'string', 'max:60'],
            'passengers.*.last_name' => ['required', 'string', 'max:60'],
            'passengers.*.dob' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'passengers.*.document_no' => ['nullable', 'string', 'max:40'],
        ];
    }
}
