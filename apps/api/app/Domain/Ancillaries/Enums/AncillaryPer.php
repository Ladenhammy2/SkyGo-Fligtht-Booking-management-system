<?php

namespace App\Domain\Ancillaries\Enums;

/** What a single purchased unit attaches to. */
enum AncillaryPer: string
{
    case Booking = 'booking';
    case Passenger = 'passenger';
    case Segment = 'segment';
    case PaxSegment = 'pax_segment';
}
