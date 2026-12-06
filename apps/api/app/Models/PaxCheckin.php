<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Checkin\Enums\PaxCheckinStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'company_id', 'flight_checkin_id', 'booking_segment_id',
    'booking_passenger_id', 'flight_seat_id', 'linked_adult_id',
    'status', 'baggage_count', 'id_verified', 'bag_added',
    'seat_override_reason', 'override_by', 'created_by', 'boarded_at',
])]
class PaxCheckin extends Model
{
    use BelongsToCompany;

    /** @return BelongsTo<FlightCheckin, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(FlightCheckin::class, 'flight_checkin_id');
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

    /** @return BelongsTo<FlightSeat, $this> */
    public function seat(): BelongsTo
    {
        return $this->belongsTo(FlightSeat::class, 'flight_seat_id');
    }

    /** @return BelongsTo<BookingPassenger, $this> */
    public function linkedAdult(): BelongsTo
    {
        return $this->belongsTo(BookingPassenger::class, 'linked_adult_id');
    }

    /** @return HasOne<BoardingPass, $this> */
    public function pass(): HasOne
    {
        return $this->hasOne(BoardingPass::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => PaxCheckinStatus::class,
            'baggage_count' => 'integer',
            'id_verified' => 'boolean',
            'bag_added' => 'boolean',
            'boarded_at' => 'datetime',
        ];
    }
}
