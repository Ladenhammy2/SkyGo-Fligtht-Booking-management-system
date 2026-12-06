<?php

declare(strict_types=1);

namespace App\Domain\Operations\Enums;

enum DisruptionBookingStatus: string
{
    case Pending = 'pending';
    case Notified = 'notified';
    case Rebooked = 'rebooked';
    case Refunded = 'refunded';
    case Expired = 'expired';

    /**
     * Rows a customer/staff action may still resolve.
     *
     * @return list<string>
     */
    public static function resolvable(): array
    {
        return [self::Pending->value, self::Notified->value];
    }
}
