<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Enums;

enum SeatType: string
{
    case Regular = 'regular';
    case Preferred = 'preferred';
    case ExtraLegroom = 'extra_legroom';
    case PremiumTwin = 'premium_twin';
    case Premium = 'premium';
}
