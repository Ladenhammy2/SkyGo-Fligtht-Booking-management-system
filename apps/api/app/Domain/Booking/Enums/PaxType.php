<?php

namespace App\Domain\Booking\Enums;

/** Glossary pax rules: ADT ≥12, CHD 2–11, INF <2 lap (no seat). */
enum PaxType: string
{
    case ADT = 'ADT';
    case CHD = 'CHD';
    case INF = 'INF';
}
