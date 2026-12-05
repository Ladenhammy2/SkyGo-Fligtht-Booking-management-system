<?php

namespace App\Domain\Pricing\Enums;

enum DiscountAppliesTo: string
{
    case Base = 'base';
    case Total = 'total';
}
