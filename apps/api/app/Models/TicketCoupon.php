<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tickets\CouponStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ticket_id', 'booking_segment_id', 'coupon_no', 'status'])]
class TicketCoupon extends Model
{
    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<BookingSegment, $this> */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(BookingSegment::class, 'booking_segment_id');
    }

    protected function casts(): array
    {
        return ['status' => CouponStatus::class];
    }
}
