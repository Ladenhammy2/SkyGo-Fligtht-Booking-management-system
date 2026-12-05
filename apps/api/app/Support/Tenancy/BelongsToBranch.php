<?php

namespace App\Support\Tenancy;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Narrows queries to the active branch when the context carries one. Rows
 * with NULL branch_id (company-wide records) stay visible — the branch
 * scope only applies to branch-owned rows.
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $builder): void {
            $context = app(CompanyContext::class);

            if ($context->branchId() !== null && $context->isScoped()) {
                $builder->where(function (Builder $q) use ($context): void {
                    $q->where(
                        $q->getModel()->qualifyColumn('branch_id'),
                        $context->branchId()
                    )->orWhereNull($q->getModel()->qualifyColumn('branch_id'));
                });
            }
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('branch_id') === null) {
                $model->setAttribute(
                    'branch_id',
                    app(CompanyContext::class)->branchId()
                );
            }
        });
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
