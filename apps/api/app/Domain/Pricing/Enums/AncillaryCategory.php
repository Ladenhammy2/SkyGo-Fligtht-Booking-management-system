<?php

namespace App\Domain\Pricing\Enums;

enum AncillaryCategory: string
{
    case SeatFee = 'seat_fee';
    case Baggage = 'baggage';
    case Meal = 'meal';
    case Priority = 'priority';
    case Lounge = 'lounge';
    case Sports = 'sports';
    case Assistance = 'assistance';
    case Other = 'other';
}
