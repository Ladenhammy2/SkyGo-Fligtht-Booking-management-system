<?php

namespace App\Models;

use App\Domain\Fleet\Enums\CabinClass;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\FareFamilyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'code', 'name', 'cabin', 'booking_class_id', 'rules', 'sort_order', 'status'])]
class FareFamily extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<FareFamilyFactory> */
    use HasFactory;

    /** @return BelongsTo<BookingClass, $this> */
    public function bookingClass(): BelongsTo
    {
        return $this->belongsTo(BookingClass::class);
    }

    /** @return HasMany<Fare, $this> */
    public function fares(): HasMany
    {
        return $this->hasMany(Fare::class);
    }

    protected function casts(): array
    {
        return [
            'cabin' => CabinClass::class,
            'rules' => 'array',
            'sort_order' => 'integer',
        ];
    }
}
