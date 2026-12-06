<?php

declare(strict_types=1);

namespace App\Domain\Servicing\Enums;

enum VoucherStatus: string
{
    case Active = 'active';
    case Redeemed = 'redeemed';
    case Void = 'void';
    case Expired = 'expired';
}
