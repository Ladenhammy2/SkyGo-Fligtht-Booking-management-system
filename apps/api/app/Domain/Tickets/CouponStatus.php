<?php

declare(strict_types=1);

namespace App\Domain\Tickets;

enum CouponStatus: string
{
    case Open = 'open';
    case Flown = 'flown';
    case Void = 'void';
    case Refunded = 'refunded';
}
