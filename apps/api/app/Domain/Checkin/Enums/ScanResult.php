<?php

declare(strict_types=1);

namespace App\Domain\Checkin\Enums;

enum ScanResult: string
{
    case Ok = 'ok';
    case Duplicate = 'dup';
    case Invalid = 'invalid';
    case Offloaded = 'offloaded';
    case WrongFlight = 'wrong_flight';
}
