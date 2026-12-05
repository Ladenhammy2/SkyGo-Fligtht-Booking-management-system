<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BookingSeatsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'leg' => ['required', 'integer', 'in:0,1'],
            'flight_seat_ids' => ['required', 'array', 'min:1', 'max:9'],
            'flight_seat_ids.*' => ['integer', 'distinct'],
        ];
    }
}
