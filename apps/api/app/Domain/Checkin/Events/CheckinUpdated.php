<?php

declare(strict_types=1);

namespace App\Domain\Checkin\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Desk-refresh pulse: emitted after any check-in/board/offload mutation so
 * the DCS table + summary footer re-fetch. Carries display counts only.
 */
final class CheckinUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public readonly int $flightId,
        public readonly int $companyId,
        public readonly int $checkedIn,
        public readonly int $boarded,
        public readonly bool $closed = false,
    ) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('flight.'.$this->flightId),
            new PrivateChannel('ops.'.$this->companyId),
        ];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'flight_id' => $this->flightId,
            'checked_in' => $this->checkedIn,
            'boarded' => $this->boarded,
            'closed' => $this->closed,
        ];
    }
}
