<?php

namespace App\Http\Requests;

use App\Models\BookingClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookingClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $bc = $this->route('booking_class');

        return [
            'code' => ['sometimes', 'string', 'max:4',
                Rule::unique('booking_classes', 'code')
                    ->where('company_id', $this->attributes->get('company_id'))
                    ->ignore($bc instanceof BookingClass ? $bc->id : $bc)],
            'name' => ['sometimes', 'string', 'max:120'],
            'cabin' => ['sometimes', Rule::in(['first', 'business', 'premium_economy', 'economy'])],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:999'],
            'is_primary' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
