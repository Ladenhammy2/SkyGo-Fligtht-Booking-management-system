<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Documents\DocumentService;
use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class GenerateDocumentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $bookingId) {}

    public function handle(DocumentService $documents): void
    {
        $booking = Booking::query()->withoutGlobalScopes()->find($this->bookingId);
        if ($booking !== null) {
            $documents->generate($booking);
        }
    }
}
