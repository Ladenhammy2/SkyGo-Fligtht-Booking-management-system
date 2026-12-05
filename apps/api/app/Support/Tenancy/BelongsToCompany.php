<?php

namespace App\Support\Tenancy;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Scopes every query to the active CompanyContext company and fills
 * company_id on create. Super-admin with no company selected (context null)
 * sees all rows; force with ->forCompany($id) or ->withoutTenancyScope().
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder): void {
            $companyId = app(CompanyContext::class)->companyId();

            if ($companyId !== null) {
                $builder->where(
                    $builder->getModel()->qualifyColumn('company_id'),
                    $companyId
                );
            }
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('company_id') === null) {
                $model->setAttribute(
                    'company_id',
                    app(CompanyContext::class)->companyId()
                );
            }
        });
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->withoutGlobalScope('company')
            ->where($this->qualifyColumn('company_id'), $companyId);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithoutTenancyScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('company');
    }
}
