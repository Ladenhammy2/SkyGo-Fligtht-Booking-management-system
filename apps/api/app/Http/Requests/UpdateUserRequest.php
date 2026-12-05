<?php

namespace App\Http\Requests;

use App\Domain\Identity\Enums\UserStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', Rule::enum(UserStatus::class)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'locale' => ['sometimes', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:40'],
        ];
    }
}
