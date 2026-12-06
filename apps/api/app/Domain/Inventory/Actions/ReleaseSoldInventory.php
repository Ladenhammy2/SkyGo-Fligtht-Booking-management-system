<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use Illuminate\Support\Facades\DB;

/** Reverse sold seats back to available (cancel/void/change) — conditional, never below 0. */
final class ReleaseSoldInventory
{
    public function run(int $flightInventoryId, int $qty): bool
    {
        return DB::table('flight_inventory')
            ->where('id', $flightInventoryId)
            ->where('sold', '>=', $qty)
            ->incrementEach(
                ['sold' => -$qty],
                ['version' => DB::raw('version + 1')],
            ) === 1;
    }
}
