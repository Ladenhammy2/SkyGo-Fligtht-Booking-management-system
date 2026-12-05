<?php

namespace App\Domain\Pricing\Enums;

/** per_booking: once · per_pax: × passengers · per_segment: × legs × pax */
enum TaxScope: string
{
    case PerBooking = 'per_booking';
    case PerPax = 'per_pax';
    case PerSegment = 'per_segment';
}
