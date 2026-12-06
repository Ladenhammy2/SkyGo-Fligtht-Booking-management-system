<?php

declare(strict_types=1);

namespace App\Domain\Operations\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Flight status transition — fans out to the flight's private feed, the
 * company ops board, and the public `status` channel. Carries only
 * display data; clients re-fetch for anything authoritative.
 */
final class FlightStatusChanged implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public readonly int $flightId,
        public readonly int $companyId,
        public readonly string $flightNumber,
        public readonly string $from,
        public readonly string $to,
    ) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('flight.'.$this->flightId),
            new PrivateChannel('ops.'.$this->companyId),
            new Channel('status'),
        ];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'flight_id' => $this->flightId,
            'flight_number' => $this->flightNumber,
            'from' => $this->from,
            'to' => $this->to,
        ];
    }
}
