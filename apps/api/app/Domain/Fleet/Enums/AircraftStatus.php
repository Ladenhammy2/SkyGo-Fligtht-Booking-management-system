<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Enums;

enum AircraftStatus: string
{
    case Active = 'active';
    case Maintenance = 'maintenance';
    case Stored = 'stored';
}
