<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired whenever a flight's seat availability changes (reserve/release/
 * expire). Broadcasts on the private `flight.{id}` channel — clients
 * re-fetch availability; the event itself never carries authority.
 */
final class SeatAvailabilityChanged implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public readonly int $flightId,
        public readonly int $seatsAvailable,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('flight.'.$this->flightId)];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'flight_id' => $this->flightId,
            'seats_available' => $this->seatsAvailable,
        ];
    }
}
