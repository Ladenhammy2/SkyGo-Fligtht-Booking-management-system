<?php

namespace App\Domain\Identity\Events;

use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after an ApprovalRequest is marked approved — owning domains
 * (e.g. Pricing) listen and execute the staged payload.
 */
final class ApprovalApproved
{
    use Dispatchable;

    public function __construct(
        public readonly ApprovalRequest $request,
        public readonly User $approver,
    ) {}
}
