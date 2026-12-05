<?php

declare(strict_types=1);

namespace App\Domain\Tickets;

enum TicketStatus: string
{
    case Issued = 'issued';
    case Void = 'void';
    case Refunded = 'refunded';
}
