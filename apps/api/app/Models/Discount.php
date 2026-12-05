<?php

namespace App\Models;

use App\Domain\Pricing\Enums\DiscountAppliesTo;
use App\Domain\Pricing\Enums\Measure;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\DiscountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['company_id', 'code', 'name', 'type', 'amount_minor', 'rate_bp', 'currency_code', 'applies_to', 'status'])]
class Discount extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<DiscountFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => Measure::class,
            'applies_to' => DiscountAppliesTo::class,
            'amount_minor' => 'integer',
            'rate_bp' => 'integer',
        ];
    }
}
