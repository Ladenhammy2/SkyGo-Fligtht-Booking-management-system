<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BookingAncillariesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['present', 'array', 'max:40'],
            'items.*.ancillary_id' => ['required', 'integer'],
            'items.*.qty' => ['nullable', 'integer', 'min:1', 'max:9'],
            'items.*.booking_segment_id' => ['nullable', 'integer'],
            'items.*.booking_passenger_id' => ['nullable', 'integer'],
        ];
    }
}
