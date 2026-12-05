<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Payments\Services\PaymentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class ProcessPaymentEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public readonly int $eventId) {}

    public function handle(PaymentService $payments): void
    {
        $payments->processEvent($this->eventId);
    }
}
