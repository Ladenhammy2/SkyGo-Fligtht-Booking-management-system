<?php

namespace App\Models;

use App\Domain\Ancillaries\Enums\AncillaryPer;
use App\Domain\Pricing\Enums\AncillaryCategory;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\AncillaryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id', 'code', 'name', 'category', 'per', 'status',
    'max_per_booking', 'max_per_pax', 'max_per_segment',
    'window_open_hours', 'window_close_hours',
    'priced', 'refundable', 'void_hours', 'description',
])]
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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'category' => AncillaryCategory::class,
            'per' => AncillaryPer::class,
            'priced' => 'boolean',
            'refundable' => 'boolean',
        ];
    }
}
