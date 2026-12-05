<?php

namespace App\Domain\Identity\Enums;

enum BranchType: string
{
    case Headquarters = 'hq';
    case Office = 'office';
    case AirportCounter = 'airport_counter';
}
