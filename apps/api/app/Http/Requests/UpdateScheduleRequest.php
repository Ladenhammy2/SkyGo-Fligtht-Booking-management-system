<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'route_id' => ['sometimes', Rule::exists('routes', 'id')],
            'flight_number' => ['sometimes', 'string', 'max:8', 'regex:/^[A-Z0-9]{2,8}$/i'],
            'aircraft_type_id' => ['sometimes', Rule::exists('aircraft_types', 'id')],
            'aircraft_id' => ['nullable', Rule::exists('aircraft', 'id')],
            'days_of_week' => ['sometimes', 'array', 'min:1'],
            'days_of_week.*' => ['integer', 'min:1', 'max:7'],
            'valid_from' => ['sometimes', 'date'],
            'valid_to' => ['sometimes', 'date'],
            'dep_time_local' => ['sometimes', 'date_format:H:i'],
            'arr_time_local' => ['sometimes', 'date_format:H:i'],
            'arr_day_offset' => ['sometimes', 'integer', 'min:0', 'max:2'],
            'turnaround_minutes' => ['sometimes', 'integer', 'min:0', 'max:480'],
            'status' => ['sometimes', Rule::in(['draft', 'active', 'suspended'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($v): void {
            $from = $this->input('valid_from');
            $to = $this->input('valid_to');
            if ($from !== null && $to !== null && $to < $from) {
                $v->errors()->add('valid_to', 'valid_to must be on or after valid_from.');
            }
        });
    }
}
