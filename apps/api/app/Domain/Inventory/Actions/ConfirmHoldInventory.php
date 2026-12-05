<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use Illuminate\Support\Facades\DB;

/** held → sold on one inventory row — conditional on held>=qty. */
final class ConfirmHoldInventory
{
    public function run(int $flightInventoryId, int $qty): bool
    {
        return DB::table('flight_inventory')
            ->where('id', $flightInventoryId)
            ->where('held', '>=', $qty)
            ->incrementEach(
                ['sold' => $qty, 'held' => -$qty],
                ['version' => DB::raw('version + 1')],
            ) === 1;
    }
}
