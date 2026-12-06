<?php

declare(strict_types=1);

namespace App\Domain\Operations\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** New ops alert — live badge on the admin board. */
final class AlertRaised implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public readonly int $alertId,
        public readonly int $companyId,
        public readonly string $kind,
        public readonly string $severity,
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
            'alert_id' => $this->alertId,
            'kind' => $this->kind,
            'severity' => $this->severity,
        ];
    }
}
