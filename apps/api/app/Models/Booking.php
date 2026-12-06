<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus;
use App\Support\Tenancy\BelongsToBranch;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable([
    'company_id', 'branch_id', 'pnr', 'access_token', 'reference',
    'price_quote_id', 'user_id', 'status', 'payment_status', 'payment_method',
    'contact_email', 'contact_phone', 'pax', 'currency_code', 'total_minor',
    'hold_expires_at', 'meta', 'manage_token_hash', 'manage_token_expires_at',
])]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use BelongsToBranch, BelongsToCompany, HasFactory;

    /** @return BelongsTo<PriceQuote, $this> */
    public function priceQuote(): BelongsTo
    {
        return $this->belongsTo(PriceQuote::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<BookingPassenger, $this> */
    public function passengers(): HasMany
    {
        return $this->hasMany(BookingPassenger::class);
    }

    /** @return HasMany<BookingSegment, $this> */
    public function segments(): HasMany
    {
        return $this->hasMany(BookingSegment::class)->orderBy('leg');
    }

    /** @return HasMany<BookingAncillary, $this> */
    public function ancillaries(): HasMany
    {
        return $this->hasMany(BookingAncillary::class);
    }

    /** @return HasMany<BookingStatusEvent, $this> */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(BookingStatusEvent::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** @return HasManyThrough<Hold, BookingSegment, $this> */
    public function holds(): HasManyThrough
    {
        return $this->hasManyThrough(Hold::class, BookingSegment::class);
    }

    public function isHoldActive(): bool
    {
        return $this->hold_expires_at !== null && $this->hold_expires_at->isFuture();
    }

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'payment_status' => PaymentStatus::class,
            'pax' => 'array',
            'meta' => 'array',
            'total_minor' => 'integer',
            'hold_expires_at' => 'datetime',
            'manage_token_expires_at' => 'immutable_datetime',
        ];
    }
}
