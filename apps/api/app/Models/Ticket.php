<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tickets\TicketStatus;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'booking_id', 'booking_passenger_id', 'ticket_number', 'status', 'issued_at'])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use BelongsToCompany, HasFactory;

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<BookingPassenger, $this> */
    public function passenger(): BelongsTo
    {
        return $this->belongsTo(BookingPassenger::class, 'booking_passenger_id');
    }

    /** @return HasMany<TicketCoupon, $this> */
    public function coupons(): HasMany
    {
        return $this->hasMany(TicketCoupon::class);
    }

    protected function casts(): array
    {
        return ['status' => TicketStatus::class, 'issued_at' => 'datetime'];
    }
}
