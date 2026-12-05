<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Enums;

enum SeatKind: string
{
    case Seat = 'seat';
    case Aisle = 'aisle';
    case Block = 'block';
}
