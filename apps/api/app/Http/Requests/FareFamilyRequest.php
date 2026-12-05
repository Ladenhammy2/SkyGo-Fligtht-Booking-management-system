<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FareFamilyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'alpha_dash'],
            'name' => ['required', 'string', 'max:120'],
            'cabin' => ['required', Rule::in(['first', 'business', 'premium_economy', 'economy'])],
            'booking_class_id' => ['nullable', 'integer', Rule::exists('booking_classes', 'id')],
            'rules' => ['nullable', 'array'],
            'rules.refundable' => ['boolean'],
            'rules.change_fee_minor' => ['nullable', 'integer', 'min:0'],
            'rules.baggage_pieces' => ['nullable', 'integer', 'min:0', 'max:9'],
            'rules.baggage_weight_kg' => ['nullable', 'integer', 'min:0', 'max:64'],
            'rules.seat_selection' => ['nullable', Rule::in(['free', 'paid', 'none'])],
            'rules.mileage_pct' => ['nullable', 'integer', 'min:0', 'max:300'],
            'rules.priority_boarding' => ['boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
