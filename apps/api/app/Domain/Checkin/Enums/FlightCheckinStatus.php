<?php

declare(strict_types=1);

namespace App\Domain\Checkin\Enums;

enum FlightCheckinStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
}
