<?php

namespace App\Http\Requests;

use App\Support\Tenancy\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'route_id' => ['required', Rule::exists('routes', 'id')],
            'flight_number' => ['required', 'string', 'max:8', 'regex:/^[A-Z0-9]{2,8}$/i',
                Rule::unique('schedules', 'flight_number')->where(
                    fn ($q) => $q->where('company_id', app(CompanyContext::class)->companyId() ?? 0),
                )],
            'aircraft_type_id' => ['required', Rule::exists('aircraft_types', 'id')],
            'aircraft_id' => ['nullable', Rule::exists('aircraft', 'id')],
            'days_of_week' => ['required', 'array', 'min:1'],
            'days_of_week.*' => ['integer', 'min:1', 'max:7'],
            'valid_from' => ['required', 'date'],
            'valid_to' => ['required', 'date', 'after_or_equal:valid_from'],
            'dep_time_local' => ['required', 'date_format:H:i'],
            'arr_time_local' => ['required', 'date_format:H:i'],
            'arr_day_offset' => ['sometimes', 'integer', 'min:0', 'max:2'],
            'turnaround_minutes' => ['sometimes', 'integer', 'min:0', 'max:480'],
            'status' => ['sometimes', Rule::in(['draft', 'active', 'suspended'])],
        ];
    }
}
