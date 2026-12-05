<?php

namespace App\Models;

use App\Domain\Pricing\Enums\Measure;
use App\Domain\Pricing\Enums\TaxScope;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\TaxRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'code', 'name', 'scope', 'type', 'amount_minor', 'rate_bp', 'currency_code', 'sort_order', 'status'])]
class TaxRule extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<TaxRuleFactory> */
    use HasFactory;

    /** @return BelongsTo<Currency, $this> */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    protected function casts(): array
    {
        return [
            'scope' => TaxScope::class,
            'type' => Measure::class,
            'amount_minor' => 'integer',
            'rate_bp' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
