<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Actions\ConfirmHoldInventory;
use App\Domain\Inventory\Actions\ExpireHolds;
use App\Domain\Inventory\Actions\ReleaseHoldInventory;
use App\Domain\Inventory\Actions\ReleaseSoldInventory;
use App\Domain\Inventory\Actions\ReserveInventory;
use App\Domain\Inventory\Actions\ReserveSeat;
use App\Domain\Inventory\Enums\HoldStatus;
use App\Domain\Inventory\Events\SeatAvailabilityChanged;
use App\Domain\Inventory\Exceptions\ConcurrentFulfilmentWon;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\FlightSeat;
use App\Models\Hold;
use App\Models\InventoryAdjustment;
use App\Models\PaymentException;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Concurrency-safe inventory orchestration. Every mutation is an atomic
 * conditional UPDATE — InnoDB row locks serialize contention; there is no
 * read-then-write path anywhere.
 */
final class InventoryService
{
    public function __construct(
        private readonly ReserveInventory $reserveInventory,
        private readonly ReserveSeat $reserveSeat,
        private readonly ReleaseHoldInventory $releaseInventory,
        private readonly ReleaseSoldInventory $releaseSoldInventory,
        private readonly ConfirmHoldInventory $confirmInventory,
    ) {}

    /**
     * Create a hold: reserve inventory lines + optional seats atomically.
     * Idempotent on `reference` — a retry returns the existing hold.
     *
     * @param  list<array{flight_inventory_id: int, qty: int}>  $lines
     * @param  list<int>  $flightSeatIds
     */
    public function createHold(
        Flight $flight,
        array $lines,
        array $flightSeatIds = [],
        ?User $user = null,
        ?string $reference = null,
        ?int $ttlMinutes = null,
    ): Hold {
        if ($reference !== null) {
            $existing = Hold::query()->withoutGlobalScopes()
                ->where('company_id', $flight->company_id)
                ->where('reference', $reference)
                ->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $ttl = $ttlMinutes ?? $this->holdTtlMinutes($flight->company_id);

        try {
            return DB::transaction(function () use ($flight, $lines, $flightSeatIds, $user, $reference, $ttl): Hold {
                foreach ($lines as $line) {
                    $qty = (int) $line['qty'];
                    $invId = (int) $line['flight_inventory_id'];
                    if (! $this->reserveInventory->run($invId, $qty)) {
                        $row = FlightInventory::query()->find($invId);
                        throw ValidationException::withMessages([
                            'inventory' => ['Insufficient availability'
                                .($row !== null ? " on {$row->bookingClass?->code} ({$row->available} left)" : '')
                                .'.'],
                        ]);
                    }
                }

                foreach ($flightSeatIds as $seatId) {
                    if (! $this->reserveSeat->run((int) $seatId)) {
                        $seat = FlightSeat::query()->find((int) $seatId);
                        $label = $seat !== null ? ($seat->seatNumber() ?? (string) $seatId) : (string) $seatId;
                        throw ValidationException::withMessages([
                            'seats' => ["Seat {$label} was just taken — pick an alternative."],
                        ]);
                    }
                }

                $hold = Hold::query()->create([
                    'company_id' => $flight->company_id,
                    'flight_id' => $flight->id,
                    'user_id' => $user?->id,
                    'reference' => $reference,
                    'status' => HoldStatus::Active,
                    'expires_at' => now('UTC')->addMinutes($ttl),
                ]);
                foreach ($lines as $line) {
                    $hold->items()->create([
                        'flight_inventory_id' => (int) $line['flight_inventory_id'],
                        'qty' => (int) $line['qty'],
                    ]);
                }
                if ($flightSeatIds !== []) {
                    $hold->seats()->attach($flightSeatIds);
                }

                return $hold;
            });
        } catch (QueryException $e) {
            // Duplicate idempotency reference — the winner's hold stands.
            if ($reference !== null && str_contains($e->getMessage(), '1062')) {
                return Hold::query()->withoutGlobalScopes()
                    ->where('company_id', $flight->company_id)
                    ->where('reference', $reference)
                    ->firstOrFail();
            }
            throw $e;
        } finally {
            $this->broadcast($flight->id);
        }
    }

    /**
     * Release an active hold (user cancel / abandon). Idempotent.
     */
    public function releaseHold(Hold $hold): void
    {
        DB::transaction(function () use ($hold): void {
            $flipped = DB::table('holds')
                ->where('id', $hold->id)
                ->where('status', 'active')
                ->update(['status' => 'released', 'updated_at' => now('UTC')]);
            if ($flipped === 0) {
                return; // already confirmed/expired/released — no-op
            }
            $hold->loadMissing(['items', 'seats']);
            foreach ($hold->items as $item) {
                $this->releaseInventory->run($item->flight_inventory_id, $item->qty);
            }
            if ($hold->seats->isNotEmpty()) {
                DB::table('flight_seats')
                    ->whereIn('id', $hold->seats->pluck('id'))
                    ->where('status', 'held')
                    ->update(['status' => 'available', 'updated_at' => now('UTC')]);
            }
        });
        $this->broadcast($hold->flight_id);
    }

    /**
     * Un-sell confirmed inventory (post-sale cancel/void/change):
     * confirmed → released, sold → available, occupied seats freed.
     * Idempotent — a confirmed hold already released is a no-op.
     */
    public function releaseConfirmedHold(Hold $hold): void
    {
        DB::transaction(function () use ($hold): void {
            $flipped = DB::table('holds')
                ->where('id', $hold->id)
                ->where('status', 'confirmed')
                ->update(['status' => 'released', 'updated_at' => now('UTC')]);
            if ($flipped === 0) {
                return; // not confirmed — nothing to un-sell
            }
            $hold->loadMissing(['items', 'seats']);
            foreach ($hold->items as $item) {
                $this->releaseSoldInventory->run($item->flight_inventory_id, $item->qty);
            }
            if ($hold->seats->isNotEmpty()) {
                DB::table('flight_seats')
                    ->whereIn('id', $hold->seats->pluck('id'))
                    ->where('status', 'occupied')
                    ->update(['status' => 'available', 'updated_at' => now('UTC')]);
            }
        });
        $this->broadcast($hold->flight_id);
    }

    /**
     * Confirm a hold (payment received): held → sold, seats → occupied.
     * Idempotent — a second confirm on a confirmed hold is a no-op.
     * Throws 409-style validation if the hold is no longer active.
     */
    public function confirmHold(Hold $hold): void
    {
        DB::transaction(function () use ($hold): void {
            $flipped = DB::table('holds')
                ->where('id', $hold->id)
                ->where('status', 'active')
                ->update(['status' => 'confirmed', 'updated_at' => now('UTC')]);

            if ($flipped === 0) {
                $current = Hold::query()->withoutGlobalScopes()->findOrFail($hold->id);
                if ($current->status === HoldStatus::Confirmed) {
                    return; // double-confirm no-op
                }
                throw ValidationException::withMessages([
                    'hold' => ["Hold is {$current->status->value} — cannot confirm."],
                ]);
            }

            $hold->loadMissing(['items', 'seats']);
            foreach ($hold->items as $item) {
                if (! $this->confirmInventory->run($item->flight_inventory_id, $item->qty)) {
                    throw ValidationException::withMessages([
                        'hold' => ['Held inventory missing for confirmation.'],
                    ]);
                }
            }
            if ($hold->seats->isNotEmpty()) {
                DB::table('flight_seats')
                    ->whereIn('id', $hold->seats->pluck('id'))
                    ->where('status', 'held')
                    ->update(['status' => 'occupied', 'updated_at' => now('UTC')]);
            }
        });
        $this->broadcast($hold->flight_id);
    }

    /**
     * §6 late-payment hook: payment arrived after the hold lapsed.
     * The hold's status is claimed FIRST inside one transaction — a racing
     * fulfiller gets 0 rows and backs out — then inventory is re-acquired
     * and seats re-occupied atomically; any failure rolls everything back
     * (including the claim) and the hold is queued for admin.
     *
     * @return bool true when fulfilled, false when queued for admin
     */
    public function onPaymentReceived(Hold $hold): bool
    {
        $hold->refresh();

        return match ($hold->status) {
            HoldStatus::Confirmed => true,
            HoldStatus::Active => $this->confirmActiveHold($hold),
            default => $this->fulfilLapsedHold($hold),
        };
    }

    private function confirmActiveHold(Hold $hold): bool
    {
        try {
            $this->confirmHold($hold);

            return true;
        } catch (ValidationException) {
            // Status moved under us — already confirmed is still fulfilled.
            return $this->resolveOrQueue($hold);
        }
    }

    private function fulfilLapsedHold(Hold $hold): bool
    {
        $hold->loadMissing(['items', 'seats']);

        try {
            DB::transaction(function () use ($hold): void {
                $flipped = DB::table('holds')
                    ->where('id', $hold->id)
                    ->whereIn('status', ['expired', 'released'])
                    ->update(['status' => 'confirmed', 'updated_at' => now('UTC')]);

                if ($flipped === 0) {
                    throw new ConcurrentFulfilmentWon;
                }

                foreach ($hold->items as $item) {
                    if (! $this->reserveInventory->run($item->flight_inventory_id, $item->qty)
                        || ! $this->confirmInventory->run($item->flight_inventory_id, $item->qty)) {
                        throw ValidationException::withMessages([
                            'hold' => ['Inventory is no longer available to fulfil this late payment.'],
                        ]);
                    }
                }

                // Seats freed at expiry may have been re-sold — only occupy
                // seats that are still free; a shortfall aborts the fulfil.
                if ($hold->seats->isNotEmpty()) {
                    $occupied = DB::table('flight_seats')
                        ->whereIn('id', $hold->seats->pluck('id'))
                        ->where('status', 'available')
                        ->update(['status' => 'occupied', 'updated_at' => now('UTC')]);
                    if ($occupied !== $hold->seats->count()) {
                        throw ValidationException::withMessages([
                            'seats' => ['One or more previously-held seats have been re-sold.'],
                        ]);
                    }
                }
            });
        } catch (ConcurrentFulfilmentWon|ValidationException) {
            return $this->resolveOrQueue($hold);
        }

        $this->broadcast($hold->flight_id);

        return true;
    }

    /** Confirmed means someone fulfilled; anything else goes to the queue. */
    private function resolveOrQueue(Hold $hold): bool
    {
        if ($hold->refresh()->status === HoldStatus::Confirmed) {
            return true;
        }

        $hold->loadMissing(['items', 'seats']);
        PaymentException::query()->create([
            'company_id' => $hold->company_id,
            'hold_id' => $hold->id,
            'flight_id' => $hold->flight_id,
            'type' => 'payment_received_unfulfilled',
            'payload' => [
                'reference' => $hold->reference,
                'items' => $hold->items->map(fn ($i) => [
                    'flight_inventory_id' => $i->flight_inventory_id,
                    'qty' => $i->qty,
                ])->all(),
                'seat_ids' => $hold->seats->pluck('id')->all(),
            ],
            'status' => 'pending',
        ]);

        return false;
    }

    /**
     * Audited authorized adjustment. Overbooking is off by default:
     * Σ authorized per cabin must stay ≤ cabin seat count unless the row
     * (or this adjustment) explicitly allows it.
     */
    public function adjustAuthorized(
        FlightInventory $inventory,
        int $delta,
        string $reason,
        ?User $user = null,
        bool $overbooking = false,
    ): FlightInventory {
        return DB::transaction(function () use ($inventory, $delta, $reason, $user, $overbooking): FlightInventory {
            // Serialize per flight — the cabin-capacity SUM() below must not
            // interleave with a concurrent adjustment on a sibling row.
            Flight::query()->whereKey($inventory->flight_id)->lockForUpdate()->firstOrFail();
            $inventory->refresh();

            if ($overbooking && ! $inventory->overbooking_allowed) {
                DB::table('flight_inventory')
                    ->where('id', $inventory->id)
                    ->update(['overbooking_allowed' => true]);
                $inventory->overbooking_allowed = true;
            }

            // Cabin-capacity validation against physical seats.
            if ($delta > 0 && ! $inventory->overbooking_allowed) {
                $seats = (int) DB::table('flight_seats')
                    ->where('flight_id', $inventory->flight_id)
                    ->where('cabin', $inventory->cabin->value)
                    ->where('kind', 'seat')
                    ->count();
                $authorized = (int) DB::table('flight_inventory')
                    ->where('flight_id', $inventory->flight_id)
                    ->where('cabin', $inventory->cabin->value)
                    ->sum('authorized');
                if ($authorized + $delta > $seats) {
                    throw ValidationException::withMessages([
                        'authorized' => [
                            "Cabin {$inventory->cabin->value} has {$seats} physical seats — "
                            .'Σ authorized would reach '.($authorized + $delta)
                            .'. Pass overbooking=1 to override.',
                        ],
                    ]);
                }
            }

            $before = $inventory->authorized;
            $flipped = DB::table('flight_inventory')
                ->where('id', $inventory->id)
                ->whereRaw('authorized + ? >= sold + held', [$delta])
                ->incrementEach(
                    ['authorized' => $delta],
                    ['version' => DB::raw('version + 1')],
                );
            if ($flipped === 0) {
                throw ValidationException::withMessages([
                    'authorized' => ["Adjustment would push authorized below sold+held ({$inventory->sold}+{$inventory->held})."],
                ]);
            }

            InventoryAdjustment::query()->create([
                'flight_inventory_id' => $inventory->id,
                'user_id' => $user?->id,
                'delta' => $delta,
                'authorized_before' => $before,
                'authorized_after' => $before + $delta,
                'overbooking_allowed' => $inventory->overbooking_allowed,
                'reason' => $reason,
            ]);

            return $inventory->refresh();
        });
    }

    /**
     * Availability read model — cached a few seconds, NEVER authoritative.
     * Real reservations still go through the atomic UPDATEs.
     *
     * @return array{flight_id: int, classes: list<array{id: int, booking_class_id: int|null, cabin: string, code: string|null, authorized: int, sold: int, held: int, available: int, overbooking_allowed: bool}>, seats: array{available: int, held: int, sold: int, blocked: int}}
     */
    public function availability(Flight $flight): array
    {
        return Cache::remember("inv:avail:{$flight->id}", 5, function () use ($flight): array {
            $rows = FlightInventory::query()
                ->where('flight_id', $flight->id)
                ->with('bookingClass')
                ->orderBy('id')
                ->get();
            $seatCounts = FlightSeat::query()
                ->where('flight_id', $flight->id)
                ->selectRaw('status, COUNT(*) as n')
                ->groupBy('status')
                ->pluck('n', 'status');

            return [
                'flight_id' => $flight->id,
                'classes' => array_values($rows->map(fn ($r) => [
                    'id' => $r->id,
                    'booking_class_id' => $r->booking_class_id,
                    'cabin' => $r->cabin->value,
                    'code' => $r->bookingClass?->code,
                    'authorized' => $r->authorized,
                    'sold' => $r->sold,
                    'held' => $r->held,
                    'available' => $r->available,
                    'overbooking_allowed' => $r->overbooking_allowed,
                ])->all()),
                'seats' => [
                    'available' => (int) ($seatCounts['available'] ?? 0),
                    'held' => (int) ($seatCounts['held'] ?? 0),
                    'sold' => (int) (($seatCounts['sold'] ?? 0) + ($seatCounts['occupied'] ?? 0)),
                    'blocked' => (int) ($seatCounts['blocked'] ?? 0),
                ],
            ];
        });
    }

    /** @return array{claimed: int, expired: int, worker: string} */
    public function expireBatch(int $batch = 100, ?string $worker = null): array
    {
        return app(ExpireHolds::class)->run($batch, $worker);
    }

    private function broadcast(int $flightId): void
    {
        $count = (int) FlightSeat::query()
            ->where('flight_id', $flightId)->where('status', 'available')->count();
        event(new SeatAvailabilityChanged($flightId, $count));
        Cache::forget("inv:avail:{$flightId}");
    }

    private function holdTtlMinutes(int $companyId): int
    {
        $v = Setting::get('inventory.hold_ttl_minutes', 15, $companyId);

        return is_numeric($v) ? max(1, (int) $v) : 15;
    }
}
