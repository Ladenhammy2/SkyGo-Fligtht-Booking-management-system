<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Operations\Enums\DisruptionBookingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'disruption_id', 'booking_id', 'status',
    'notified_at', 'resolved_at', 'resolution',
])]
class DisruptionBooking extends Model
{
    /** @return BelongsTo<Disruption, $this> */
    public function disruption(): BelongsTo
    {
        return $this->belongsTo(Disruption::class);
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => DisruptionBookingStatus::class,
            'notified_at' => 'datetime',
            'resolved_at' => 'datetime',
            'resolution' => 'array',
        ];
    }
}
