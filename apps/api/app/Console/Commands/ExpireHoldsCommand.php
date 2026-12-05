<?php

namespace App\Console\Commands;

use App\Domain\Inventory\Actions\ExpireHolds;
use Illuminate\Console\Command;

class ExpireHoldsCommand extends Command
{
    protected $signature = 'inventory:expire-holds {--batch=100} {--worker=}';

    protected $description = 'Claim-and-release expired inventory holds (§6 multi-worker safe).';

    public function handle(ExpireHolds $expire): int
    {
        $result = $expire->run(
            (int) $this->option('batch'),
            $this->option('worker'),
        );
        $this->info("worker={$result['worker']} claimed={$result['claimed']} expired={$result['expired']}");

        return self::SUCCESS;
    }
}
