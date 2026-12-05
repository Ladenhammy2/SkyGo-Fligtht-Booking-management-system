<?php

declare(strict_types=1);

namespace App\Domain\Network\Enums;

enum FlightStatus: string
{
    case Scheduled = 'scheduled';
    case Delayed = 'delayed';
    case Boarding = 'boarding';
    case Departed = 'departed';
    case Arrived = 'arrived';
    case Cancelled = 'cancelled';

    /** @return list<self> allowed transitions from this status */
    public function transitions(): array
    {
        return match ($this) {
            self::Scheduled => [self::Delayed, self::Boarding, self::Departed, self::Cancelled],
            self::Delayed => [self::Boarding, self::Departed, self::Cancelled],
            self::Boarding => [self::Departed, self::Cancelled],
            self::Departed => [self::Arrived],
            self::Arrived, self::Cancelled => [],
        };
    }
}
