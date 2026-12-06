<?php

declare(strict_types=1);

namespace App\Domain\Operations\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Disruption case progress — opened, a row resolved, or the whole case
 * closed. Ops board refreshes its affected-pax counters off this.
 */
final class DisruptionUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public readonly int $disruptionId,
        public readonly int $companyId,
        public readonly int $flightId,
        public readonly string $kind,
    ) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('ops.'.$this->companyId)];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'disruption_id' => $this->disruptionId,
            'flight_id' => $this->flightId,
            'kind' => $this->kind,
        ];
    }
}
