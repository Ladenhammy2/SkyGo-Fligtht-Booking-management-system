<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Enums;

enum SeatMapTemplateStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';
}
