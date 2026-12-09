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
    // Bundle add-ons — partner-fulfilled stays/mobility sold per booking.
    case Hotel = 'hotel';
    case Transfer = 'transfer';
    case Car = 'car';
    case Other = 'other';
}
