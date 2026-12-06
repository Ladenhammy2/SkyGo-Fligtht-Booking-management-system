<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ancillaries\Enums\BookingAncillaryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'booking_id', 'ancillary_id', 'booking_segment_id', 'booking_passenger_id',
    'qty', 'status', 'emd_number', 'issued_at', 'payment_id',
    'unit_minor', 'total_minor', 'meta',
])]
class BookingAncillary extends Model
{
    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Ancillary, $this> */
    public function ancillary(): BelongsTo
    {
        return $this->belongsTo(Ancillary::class);
    }

    /** @return BelongsTo<BookingSegment, $this> */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(BookingSegment::class, 'booking_segment_id');
    }

    /** @return BelongsTo<BookingPassenger, $this> */
    public function passenger(): BelongsTo
    {
        return $this->belongsTo(BookingPassenger::class, 'booking_passenger_id');
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_minor' => 'integer',
            'total_minor' => 'integer',
            'status' => BookingAncillaryStatus::class,
            'issued_at' => 'datetime',
            'meta' => 'array',
        ];
    }
}
