<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['hold_id', 'flight_seat_id'])]
class HoldSeat extends Model
{
    /** @return BelongsTo<Hold, $this> */
    public function hold(): BelongsTo
    {
        return $this->belongsTo(Hold::class);
    }

    /** @return BelongsTo<FlightSeat, $this> */
    public function flightSeat(): BelongsTo
    {
        return $this->belongsTo(FlightSeat::class);
    }
}
