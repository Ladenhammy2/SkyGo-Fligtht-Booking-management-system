<?php

declare(strict_types=1);

namespace App\Broadcasting;

use App\Support\Tenancy\CompanyContext;

/**
 * `private-ops.{companyId}` — ops board feed (status changes,
 * disruptions, alerts). Staff of the channel's company (own company or
 * the selected tenant context), or super-admin.
 */
class OpsChannel
{
    public function join(mixed $user, string $companyId): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }
        $contextCompany = app(CompanyContext::class)->companyId();

        return (int) $user->company_id === (int) $companyId
            || (int) $contextCompany === (int) $companyId;
    }
}
