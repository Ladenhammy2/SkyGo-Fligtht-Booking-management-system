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
            'rules' => ['nullable', 'array'],
            'rules.refundable' => ['boolean'],
            'rules.refund_fee_minor' => ['nullable', 'integer', 'min:0'],
            'rules.changeable' => ['boolean'],
            'rules.change_fee_minor' => ['nullable', 'integer', 'min:0'],
            'rules.baggage_pieces' => ['nullable', 'integer', 'min:0', 'max:9'],
            'rules.baggage_weight_kg' => ['nullable', 'integer', 'min:0', 'max:64'],
            'rules.seat_selection' => ['nullable', Rule::in(['free', 'paid', 'none'])],
            'rules.mileage_pct' => ['nullable', 'integer', 'min:0', 'max:300'],
            'rules.priority_boarding' => ['boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:999'],
            'is_primary' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
