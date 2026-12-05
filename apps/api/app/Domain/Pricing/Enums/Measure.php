<?php

namespace App\Domain\Pricing\Enums;

/** Shared fixed-amount vs percentage measure for taxes & discounts. */
enum Measure: string
{
    case Fixed = 'fixed';
    case Percent = 'percent';
}
