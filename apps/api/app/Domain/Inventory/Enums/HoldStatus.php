<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

enum HoldStatus: string
{
    case Active = 'active';
    case Releasing = 'releasing';
    case Confirmed = 'confirmed';
    case Expired = 'expired';
    case Released = 'released';
    case Consumed = 'consumed';
}
