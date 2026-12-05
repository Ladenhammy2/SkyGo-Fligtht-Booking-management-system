<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

enum PaymentExceptionStatus: string
{
    case Pending = 'pending';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';
}
