<?php

namespace App\Support\Tenancy;

use App\Models\Branch;
use App\Models\Company;

/**
 * Request-scoped holder for the active company/branch. Registered as a
 * container `scoped` binding, so each HTTP request and each queue job gets a
 * fresh instance; global scopes and auto-fill read from here.
 */
final class CompanyContext
{
    private ?int $companyId = null;

    private ?int $branchId = null;

    private ?Company $company = null;

    private ?Branch $branch = null;

    public function companyId(): ?int
    {
        return $this->companyId;
    }

    public function branchId(): ?int
    {
        return $this->branchId;
    }

    public function company(): ?Company
    {
        if ($this->companyId === null) {
            return null;
        }

        return $this->company ??= Company::query()->find($this->companyId);
    }

    public function branch(): ?Branch
    {
        if ($this->branchId === null) {
            return null;
        }

        return $this->branch ??= Branch::query()->find($this->branchId);
    }

    public function setCompanyId(?int $companyId): void
    {
        $this->companyId = $companyId;
        $this->company = null;

        if ($this->branch?->company_id !== $companyId) {
            $this->branchId = null;
            $this->branch = null;
        }
    }

    public function setBranchId(?int $branchId): void
    {
        $this->branchId = $branchId;
        $this->branch = null;
    }

    /** True when queries are constrained to a single company. */
    public function isScoped(): bool
    {
        return $this->companyId !== null;
    }
}
