<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Populates CompanyContext for the request.
 *
 * Staff: own company by default; may switch via X-Company-Id to any company
 * they belong to (super-admin: any company). X-Branch-Id selects a branch
 * inside the resolved company.
 *
 * Customers/guests: always the configured default company — booking pages,
 * content and inventory are all company-scoped.
 */
class ResolveCompanyContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(CompanyContext::class);
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null && $user->isStaff()) {
            $context->setCompanyId($this->resolveStaffCompany($request, $user));
            $context->setBranchId($this->resolveStaffBranch($request, $user, $context));
        } else {
            $context->setCompanyId($this->defaultCompanyId($request));
        }

        return $next($request);
    }

    private function resolveStaffCompany(Request $request, User $user): ?int
    {
        $requested = $this->headerInt($request, 'X-Company-Id');

        if ($requested !== null
            && ($user->isSuperAdmin() || $user->company_id === $requested)
            && Company::query()->whereKey($requested)->where('status', 'active')->exists()) {
            return $requested;
        }

        // Super-admin with nothing selected sees all companies (null = unscoped).
        return $user->isSuperAdmin() ? $requested : $user->company_id;
    }

    private function resolveStaffBranch(Request $request, User $user, CompanyContext $context): ?int
    {
        $requested = $this->headerInt($request, 'X-Branch-Id');

        if ($requested !== null
            && $context->companyId() !== null
            && Branch::query()->whereKey($requested)
                ->where('company_id', $context->companyId())
                ->where('status', 'active')->exists()) {
            return $requested;
        }

        // Default: the user's home branch when it belongs to the resolved company.
        if ($user->branch_id !== null
            && $context->companyId() !== null
            && Branch::query()->whereKey($user->branch_id)
                ->where('company_id', $context->companyId())->exists()) {
            return $user->branch_id;
        }

        return null;
    }

    private function defaultCompanyId(Request $request): ?int
    {
        // Single indexed lookup — deliberately NOT cached: a cached id
        // breaks under transaction-rolled-back RefreshDatabase tests.
        return Company::query()
            ->where('code', $this->publicCompanyCode($request))
            ->where('status', 'active')
            ->value('id');
    }

    /**
     * Host → company resolution for the public site (multi-tenant go-live):
     * `skygo.public_companies` maps hostnames to company codes; anything
     * unmapped falls back to the configured default company.
     */
    private function publicCompanyCode(Request $request): string
    {
        $map = (array) config('skygo.public_companies', []);
        $host = strtolower(trim(explode(',', $request->getHost())[0]));

        return isset($map[$host])
            ? (string) $map[$host]
            : (string) config('skygo.default_company_code');
    }

    private function headerInt(Request $request, string $name): ?int
    {
        $value = $request->header($name);

        return $value !== null && ctype_digit($value) ? (int) $value : null;
    }
}
