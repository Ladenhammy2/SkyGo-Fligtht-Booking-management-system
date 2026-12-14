<?php

namespace App\Http\Requests;

use App\Domain\Ancillaries\Enums\AncillaryPer;
use App\Domain\Pricing\Enums\AncillaryCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AncillaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', 'alpha_dash'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::enum(AncillaryCategory::class)],
            'per' => ['sometimes', Rule::enum(AncillaryPer::class)],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'max_per_booking' => ['nullable', 'integer', 'min:1', 'max:99'],
            'max_per_pax' => ['nullable', 'integer', 'min:1', 'max:99'],
            'max_per_segment' => ['nullable', 'integer', 'min:1', 'max:99'],
            'window_open_hours' => ['nullable', 'integer', 'min:0', 'max:8760'],
            'window_close_hours' => ['nullable', 'integer', 'min:0', 'max:8760'],
            'priced' => ['sometimes', 'boolean'],
            'refundable' => ['sometimes', 'boolean'],
            'void_hours' => ['sometimes', 'integer', 'min:0', 'max:720'],
            'description' => ['nullable', 'string', 'max:255'],
            'prices' => ['sometimes', 'array'],
            'prices.*.route_id' => ['nullable', 'integer', Rule::exists('routes', 'id')],
            'prices.*.seat_type' => ['nullable', 'string', 'max:30'],
            'prices.*.booking_class_id' => ['nullable', 'integer', Rule::exists('booking_classes', 'id')],
            'prices.*.currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'prices.*.amount_minor' => ['required', 'integer', 'min:0'],
        ];
    }
}
