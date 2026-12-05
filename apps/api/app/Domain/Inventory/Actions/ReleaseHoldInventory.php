<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use Illuminate\Support\Facades\DB;

/** Reverse a hold's held seats back to available — conditional, never below 0. */
final class ReleaseHoldInventory
{
    public function run(int $flightInventoryId, int $qty): bool
    {
        return DB::table('flight_inventory')
            ->where('id', $flightInventoryId)
            ->where('held', '>=', $qty)
            ->incrementEach(
                ['held' => -$qty],
                ['version' => DB::raw('version + 1')],
            ) === 1;
    }
}
