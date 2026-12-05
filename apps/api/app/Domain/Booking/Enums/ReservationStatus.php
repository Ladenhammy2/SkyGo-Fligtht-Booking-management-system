<?php

namespace App\Domain\Booking\Enums;

/**
 * reservation_status machine — one of THREE independent booking states
 * (reservation / payment / ticketing). Transitions allowed only through
 * Action classes which also write history rows and fire events.
 */
enum ReservationStatus: string
{
    case Draft = 'draft';
    case Held = 'held';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Held, self::Cancelled],
            self::Held => [self::Confirmed, self::Cancelled, self::Expired],
            self::Confirmed => [self::Cancelled],
            self::Cancelled, self::Expired => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isTerminal(): bool
    {
        return $this === self::Cancelled || $this === self::Expired;
    }
}
