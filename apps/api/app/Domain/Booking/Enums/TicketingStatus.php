<?php

namespace App\Domain\Booking\Enums;

/**
 * ticketing_status machine — see ReservationStatus docblock.
 */
enum TicketingStatus: string
{
    case NotIssued = 'not_issued';
    case Issued = 'issued';
    case Reissued = 'reissued';
    case Voided = 'voided';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::NotIssued => [self::Issued, self::Voided],
            self::Issued => [self::Reissued, self::Voided],
            self::Reissued => [self::Voided],
            self::Voided => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }
}
