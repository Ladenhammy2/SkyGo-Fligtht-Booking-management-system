<?php

declare(strict_types=1);

namespace App\Domain\Operations\Enums;

enum DisruptionKind: string
{
    case Delay = 'delay';
    case Cancel = 'cancel';
}
