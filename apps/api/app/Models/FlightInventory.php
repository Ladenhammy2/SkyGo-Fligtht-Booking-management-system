<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fleet\Enums\CabinClass;
use Database\Factories\FlightInventoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'flight_id', 'booking_class_id', 'cabin', 'authorized', 'sold', 'held',
    'version', 'overbooking_allowed',
])]
class FlightInventory extends Model
{
    /** @use HasFactory<FlightInventoryFactory> */
    use HasFactory;

    protected $table = 'flight_inventory';

    /** @return BelongsTo<Flight, $this> */
    public function flight(): BelongsTo
    {
        return $this->belongsTo(Flight::class);
    }

    /** @return BelongsTo<BookingClass, $this> */
    public function bookingClass(): BelongsTo
    {
        return $this->belongsTo(BookingClass::class);
    }

    /** @return HasMany<InventoryAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(InventoryAdjustment::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cabin' => CabinClass::class,
            'authorized' => 'integer',
            'sold' => 'integer',
            'held' => 'integer',
            'available' => 'integer',
            'version' => 'integer',
            'overbooking_allowed' => 'boolean',
        ];
    }
}
