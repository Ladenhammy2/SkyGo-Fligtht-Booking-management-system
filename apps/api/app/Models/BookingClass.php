<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fleet\Enums\CabinClass;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\BookingClassFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code', 'name', 'cabin', 'sort_order', 'is_primary', 'rules', 'status', 'company_id',
])]
class BookingClass extends Model
{
    use Auditable;
    use BelongsToCompany;

    /** @use HasFactory<BookingClassFactory> */
    use HasFactory;

    /** @return HasMany<FlightInventory, $this> */
    public function inventory(): HasMany
    {
        return $this->hasMany(FlightInventory::class);
    }

    /** @return HasMany<Fare, $this> */
    public function fares(): HasMany
    {
        return $this->hasMany(Fare::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cabin' => CabinClass::class,
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
            'rules' => 'array',
        ];
    }
}
