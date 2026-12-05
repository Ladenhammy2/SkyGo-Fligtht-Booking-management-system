<?php

namespace App\Http\Requests;

use App\Support\Tenancy\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFlightRequest extends FormRequest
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
                Rule::unique('flights', 'flight_number')->where(
                    fn ($q) => $q
                        ->where('company_id', app(CompanyContext::class)->companyId() ?? 0)
                        ->whereDate('flight_date', $this->input('flight_date') ?? ''),
                )],
            'flight_date' => ['required', 'date'],
            'dep_time_local' => ['required', 'date_format:H:i'],
            'arr_time_local' => ['required', 'date_format:H:i'],
            'arr_day_offset' => ['sometimes', 'integer', 'min:0', 'max:2'],
            'aircraft_type_id' => ['required', Rule::exists('aircraft_types', 'id')],
            'aircraft_id' => ['nullable', Rule::exists('aircraft', 'id')],
            'dep_terminal' => ['nullable', 'string', 'max:8'],
            'dep_gate' => ['nullable', 'string', 'max:8'],
            'arr_terminal' => ['nullable', 'string', 'max:8'],
            'arr_gate' => ['nullable', 'string', 'max:8'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
