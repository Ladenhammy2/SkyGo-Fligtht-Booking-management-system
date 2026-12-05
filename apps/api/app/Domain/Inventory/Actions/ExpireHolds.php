<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\HoldStatus;
use App\Domain\Inventory\Events\SeatAvailabilityChanged;
use App\Models\Hold;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * §6 claim-then-process expiry — MariaDB 10.4 has no SKIP LOCKED.
 *
 * 1. Atomically flip expired active holds to 'releasing' + stamp the worker
 *    (claimed_by/claimed_at). Other workers' claim UPDATE only touches
 *    status='active' (plus stale 'releasing' past the claim timeout), so
 *    each hold is processed by exactly one worker at a time.
 * 2. Each claimed hold is released in its own transaction: held decrements
 *    are conditional (held >= qty), seats go back to available.
 * 3. If a worker dies mid-process, its 'releasing' rows become reclaimable
 *    after CLAIM_TIMEOUT_SECONDS.
 */
final class ExpireHolds
{
    public const CLAIM_TIMEOUT_SECONDS = 60;

    /**
     * @return array{claimed: int, expired: int, worker: string}
     */
    public function run(int $batch = 100, ?string $worker = null): array
    {
        $worker ??= 'w'.Str::random(12);
        $now = now('UTC');

        // Claim: expired actives + stale releasing rows (dead workers).
        $claimed = DB::table('holds')
            ->where(function ($q) use ($now): void {
                $q->where(function ($q2) use ($now): void {
                    $q2->where('status', 'active')
                        ->where('expires_at', '<', $now);
                })->orWhere(function ($q2) use ($now): void {
                    $q2->where('status', 'releasing')
                        ->where('claimed_at', '<', $now->copy()->subSeconds(self::CLAIM_TIMEOUT_SECONDS));
                });
            })
            ->orderBy('expires_at')
            ->limit($batch)
            ->update([
                'status' => 'releasing',
                'claimed_by' => $worker,
                'claimed_at' => $now,
                'updated_at' => $now,
            ]);

        if ($claimed === 0) {
            return ['claimed' => 0, 'expired' => 0, 'worker' => $worker];
        }

        $holds = Hold::query()->withoutGlobalScopes()
            ->where('status', HoldStatus::Releasing)
            ->where('claimed_by', $worker)
            ->with(['items', 'seats'])
            ->get();

        $expired = 0;
        foreach ($holds as $hold) {
            DB::transaction(function () use ($hold): void {
                $ts = now('UTC');
                foreach ($hold->items as $item) {
                    app(ReleaseHoldInventory::class)->run(
                        $item->flight_inventory_id, $item->qty,
                    );
                }
                if ($hold->seats->isNotEmpty()) {
                    DB::table('flight_seats')
                        ->whereIn('id', $hold->seats->pluck('id'))
                        ->where('status', 'held')
                        ->update(['status' => 'available', 'updated_at' => $ts]);
                }
                DB::table('holds')
                    ->where('id', $hold->id)
                    ->where('status', 'releasing')
                    ->where('claimed_by', $hold->claimed_by)
                    ->update(['status' => 'expired', 'updated_at' => $ts]);
            });
            $expired++;
            $this->broadcast($hold->flight_id);
        }

        return ['claimed' => $claimed, 'expired' => $expired, 'worker' => $worker];
    }

    private function broadcast(int $flightId): void
    {
        $count = DB::table('flight_seats')
            ->where('flight_id', $flightId)->where('status', 'available')->count();
        event(new SeatAvailabilityChanged($flightId, (int) $count));
    }
}
