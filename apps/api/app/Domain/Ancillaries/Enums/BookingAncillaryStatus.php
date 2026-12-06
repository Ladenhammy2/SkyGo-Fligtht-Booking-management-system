<?php

namespace App\Domain\Ancillaries\Enums;

enum BookingAncillaryStatus: string
{
    case Pending = 'pending';
    case Issued = 'issued';
    case Voided = 'voided';
    case Refunded = 'refunded';

    /**
     * Statuses that still count toward the booking total + purchase limits.
     *
     * @return list<string>
     */
    public static function active(): array
    {
        return [self::Pending->value, self::Issued->value];
    }
}
