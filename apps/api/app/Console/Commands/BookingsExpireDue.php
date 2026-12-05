<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Booking\Services\BookingService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bookings:expire-due {--batch=200}')]
#[Description('Expire bookings whose hold deadline lapsed; releases inventory.')]
class BookingsExpireDue extends Command
{
    public function handle(BookingService $bookings): int
    {
        $n = $bookings->expireDue((int) $this->option('batch'));
        if ($n > 0) {
            $this->info("Expired {$n} booking(s).");
        }

        return self::SUCCESS;
    }
}
