<?php

declare(strict_types=1);

namespace App\Domain\Servicing\Enums;

enum RefundMethod: string
{
    case Provider = 'provider'; // original rail — provider-side reversal
    case Manual = 'manual';     // cash/bank out-of-band, staff-recorded
    case Voucher = 'voucher';   // airline credit — no money moves
}
