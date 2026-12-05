<?php

namespace App\Http\Requests;

use App\Support\Tenancy\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRouteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'origin_airport_id' => ['required', Rule::exists('airports', 'id'),
                Rule::unique('routes', 'origin_airport_id')->where(
                    fn ($q) => $q
                        ->where('destination_airport_id', $this->input('destination_airport_id'))
                        ->where('company_id', app(CompanyContext::class)->companyId() ?? 0),
                )],
            'destination_airport_id' => ['required', 'different:origin_airport_id', Rule::exists('airports', 'id')],
            'airline_id' => ['nullable', Rule::exists('airlines', 'id')],
            'distance_nm' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
