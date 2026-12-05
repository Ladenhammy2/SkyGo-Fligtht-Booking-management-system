<?php

namespace App\Support\Tenancy;

/**
 * For GLOBAL reference tables (master data): records the creating company
 * for provenance but applies NO read scope — every company sees them.
 * `company_id` stays nullable so system-seeded rows have no owner.
 */
trait TracksCompany
{
    protected static function bootTracksCompany(): void
    {
        static::creating(function ($model): void {
            if ($model->company_id === null) {
                $model->company_id = app(CompanyContext::class)->companyId();
            }
        });
    }
}
