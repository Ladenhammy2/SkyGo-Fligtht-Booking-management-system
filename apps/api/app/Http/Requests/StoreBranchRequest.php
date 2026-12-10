<?php

namespace App\Http\Requests;

use App\Domain\Identity\Enums\BranchType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBranchRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_id' => ['sometimes', 'integer', 'exists:companies,id'],
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(BranchType::class)],
            'status' => ['sometimes', Rule::in(['active', 'suspended'])],
        ];
    }
}
