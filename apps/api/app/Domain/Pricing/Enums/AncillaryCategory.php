<?php

namespace App\Domain\Pricing\Enums;

enum AncillaryCategory: string
{
    case SeatFee = 'seat_fee';
    case Baggage = 'baggage';
    case Meal = 'meal';
    case Other = 'other';
}
