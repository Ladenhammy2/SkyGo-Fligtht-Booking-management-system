<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use Illuminate\Support\Facades\DB;

/**
 * Atomically move `qty` seats from available → held on one inventory row.
 * Single conditional UPDATE — InnoDB row lock serializes; affected=0 means
 * sold out. Never goes negative (CHECK + WHERE both guard).
 */
final class ReserveInventory
{
    public function run(int $flightInventoryId, int $qty): bool
    {
        return DB::table('flight_inventory')
            ->where('id', $flightInventoryId)
            ->whereRaw('authorized - sold - held >= ?', [$qty])
            ->incrementEach(
                ['held' => $qty],
                ['version' => DB::raw('version + 1')],
            ) === 1;
    }
}
