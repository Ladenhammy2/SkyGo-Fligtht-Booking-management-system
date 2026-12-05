<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use Illuminate\Support\Facades\DB;

/**
 * Atomically claim one flight seat: available → held. affected must be 1 —
 * anything else means the seat was just taken or is blocked.
 */
final class ReserveSeat
{
    public function run(int $flightSeatId): bool
    {
        return DB::table('flight_seats')
            ->where('id', $flightSeatId)
            ->where('status', 'available')
            ->update([
                'status' => 'held',
                'updated_at' => DB::raw('UTC_TIMESTAMP(6)'),
            ]) === 1;
    }

    /** @param list<int> $flightSeatIds */
    public function runMany(array $flightSeatIds): bool
    {
        foreach ($flightSeatIds as $id) {
            if (! $this->run((int) $id)) {
                return false;
            }
        }

        return true;
    }
}
