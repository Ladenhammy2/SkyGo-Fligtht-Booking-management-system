<?php

namespace App\Models;

use App\Domain\Booking\Enums\PaxType;
use App\Domain\Pricing\Enums\TripType;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\FareFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'route_id', 'fare_family_id', 'booking_class_id', 'pax_type', 'trip_type', 'currency_code', 'amount_minor', 'travel_from', 'travel_to', 'status'])]
class Fare extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<FareFactory> */
    use HasFactory;

    /** @return BelongsTo<Route, $this> */
    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    /** @return BelongsTo<FareFamily, $this> */
    public function fareFamily(): BelongsTo
    {
        return $this->belongsTo(FareFamily::class);
    }

    /** @return BelongsTo<BookingClass, $this> */
    public function bookingClass(): BelongsTo
    {
        return $this->belongsTo(BookingClass::class);
    }

    /** @return BelongsTo<Currency, $this> */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    protected function casts(): array
    {
        return [
            'pax_type' => PaxType::class,
            'trip_type' => TripType::class,
            'amount_minor' => 'integer',
            'travel_from' => 'date',
            'travel_to' => 'date',
        ];
    }
}
