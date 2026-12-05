<?php

namespace App\Models;

use App\Domain\Pricing\Enums\AncillaryCategory;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\AncillaryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'code', 'name', 'category', 'status'])]
class Ancillary extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<AncillaryFactory> */
    use HasFactory;

    /** @return HasMany<AncillaryPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(AncillaryPrice::class);
    }

    protected function casts(): array
    {
        return ['category' => AncillaryCategory::class];
    }
}
