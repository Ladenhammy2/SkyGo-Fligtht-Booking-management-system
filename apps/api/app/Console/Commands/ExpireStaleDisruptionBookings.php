<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Operations\Services\DisruptionService;
use Illuminate\Console\Command;

class ExpireStaleDisruptionBookings extends Command
{
    protected $signature = 'disruptions:expire-stale
        {--hours= : Respond window in hours (default: operations.disruption_respond_hours)}';

    protected $description = 'Move notified-but-unanswered disruption rows to expired so cases can close';

    public function handle(DisruptionService $svc): int
    {
        $hours = (int) ($this->option('hours')
            ?: config('operations.disruption_respond_hours', 72));

        $n = $svc->expireStale($hours);
        $this->info("{$n} disruption booking(s) expired.");

        return self::SUCCESS;
    }
}
