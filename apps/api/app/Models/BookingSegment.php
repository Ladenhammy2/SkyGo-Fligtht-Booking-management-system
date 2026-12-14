<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['booking_id', 'leg', 'flight_id', 'booking_class_id', 'hold_id', 'fare_minor'])]
class BookingSegment extends Model
{
    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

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

    /** @return BelongsTo<Hold, $this> */
    public function hold(): BelongsTo
    {
        return $this->belongsTo(Hold::class);
    }

    protected function casts(): array
    {
        return ['fare_minor' => 'integer'];
    }
}
