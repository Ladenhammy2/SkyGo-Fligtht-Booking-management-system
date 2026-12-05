<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['booking_id', 'ancillary_id', 'booking_segment_id', 'qty', 'unit_minor', 'total_minor', 'meta'])]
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

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_minor' => 'integer',
            'total_minor' => 'integer',
            'meta' => 'array',
        ];
    }
}
