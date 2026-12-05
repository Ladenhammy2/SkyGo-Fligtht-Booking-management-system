<?php

declare(strict_types=1);

namespace App\Domain\Network\Enums;

enum FlightSeatStatus: string
{
    case Available = 'available';
    case Blocked = 'blocked';
    case Held = 'held';
    case Occupied = 'occupied';
}
