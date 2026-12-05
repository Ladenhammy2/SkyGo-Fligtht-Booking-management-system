<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\TracksCompany;
use Database\Factories\CityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['country_id', 'name', 'timezone', 'latitude', 'longitude', 'status', 'company_id'])]
class City extends Model
{
    /** @use HasFactory<CityFactory> */
    use Auditable, HasFactory, TracksCompany;

    /** @return BelongsTo<Country, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** @return HasMany<Airport, $this> */
    public function airports(): HasMany
    {
        return $this->hasMany(Airport::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
        ];
    }
}
