<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Enums;

enum CabinClass: string
{
    case First = 'first';
    case Business = 'business';
    case PremiumEconomy = 'premium_economy';
    case Economy = 'economy';

    /** @return list<self> */
    public static function ordered(): array
    {
        return [self::First, self::Business, self::PremiumEconomy, self::Economy];
    }
}
