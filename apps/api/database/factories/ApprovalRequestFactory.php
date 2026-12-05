<?php

namespace Database\Factories;

use App\Domain\Identity\Enums\ApprovalStatus;
use App\Models\ApprovalRequest;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ApprovalRequest> */
class ApprovalRequestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'action' => 'test.action',
            'payload' => [],
            'requested_by' => User::factory(),
            'status' => ApprovalStatus::Pending,
        ];
    }
}
