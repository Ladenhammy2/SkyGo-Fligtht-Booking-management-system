<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Enums;

enum OutboxStatus: string
{
    case Queued = 'queued';
    case Claimed = 'claimed';
    case Sent = 'sent';
    case Failed = 'failed';
}
