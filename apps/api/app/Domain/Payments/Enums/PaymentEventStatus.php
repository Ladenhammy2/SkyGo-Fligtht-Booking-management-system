<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

enum PaymentEventStatus: string
{
    case Received = 'received';
    case Processing = 'processing';
    case Processed = 'processed';
    case Ignored = 'ignored';
    case Failed = 'failed';
}
