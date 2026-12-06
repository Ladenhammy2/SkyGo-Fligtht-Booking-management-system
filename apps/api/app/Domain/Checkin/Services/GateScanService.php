<?php

declare(strict_types=1);

namespace App\Domain\Checkin\Services;

use App\Domain\Checkin\Enums\PaxCheckinStatus;
use App\Domain\Checkin\Enums\ScanResult;
use App\Domain\Checkin\Events\CheckinUpdated;
use App\Domain\Tickets\CouponStatus;
use App\Models\BoardingPass;
use App\Models\BoardingScan;
use App\Models\Flight;
use App\Models\PaxCheckin;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Gate scanner core. The barcode is NEVER trusted — it only locates the
 * boarding-pass row; every authority (flight match, void, board state) is
 * checked against the DB, and boarding is a conditional status flip.
 *
 * Offline tolerance: the PWA queue replays scans with a `client_event_id`;
 * the (boarding_pass_id, client_event_id) unique turns replays into
 * idempotent lookups returning the originally-recorded result.
 */
final class GateScanService
{
    public function __construct(private readonly CheckinService $checkins) {}

    /**
     * @return array{result: ScanResult, scan: BoardingScan, passenger: ?string, seat: ?string}
     */
    public function scan(
        string $code,
        Flight $flight,
        ?string $gate,
        ?User $agent,
        ?string $clientEventId = null,
    ): array {
        $code = trim($code);
        abort_if($code === '', 422, 'Empty scan.');

        $pass = $this->findPass($code);

        return DB::transaction(function () use ($pass, $code, $flight, $gate, $agent, $clientEventId): array {
            // offline replay? the recorded result is authoritative
            if ($pass !== null && $clientEventId !== null) {
                $prior = BoardingScan::query()
                    ->where('boarding_pass_id', $pass->id)
                    ->where('client_event_id', $clientEventId)
                    ->first();
                if ($prior !== null) {
                    return $this->payload($prior, $pass);
                }
            }

            [$result, $board] = $this->evaluate($pass, $flight);

            try {
                $scan = BoardingScan::query()->create([
                    'company_id' => $flight->company_id,
                    'boarding_pass_id' => $pass?->id,
                    'code' => mb_substr($code, 0, 140),
                    'flight_id' => $flight->id,
                    'gate' => $gate,
                    'agent_id' => $agent?->id,
                    'result' => $result,
                    'client_event_id' => $clientEventId,
                    'scanned_at' => now('UTC'),
                ]);
            } catch (UniqueConstraintViolationException) {
                $prior = BoardingScan::query()
                    ->where('boarding_pass_id', $pass?->id)
                    ->where('client_event_id', $clientEventId)
                    ->firstOrFail();

                return $this->payload($prior, $pass);
            }

            if ($board && $pass !== null) {
                $this->markBoarded($pass->paxCheckin);
            }

            return $this->payload($scan, $pass);
        });
    }

    /**
     * Offline-queue flush — each entry processed like a live scan.
     *
     * @param  list<array{code?: string, gate?: ?string, client_event_id?: ?string}>  $scans
     * @return list<array{result: ScanResult, scan: BoardingScan, passenger: ?string, seat: ?string}>
     */
    public function scanBatch(Flight $flight, array $scans, ?User $agent): array
    {
        $out = [];
        foreach ($scans as $entry) {
            $out[] = $this->scan(
                (string) ($entry['code'] ?? ''),
                $flight,
                $entry['gate'] ?? null,
                $agent,
                $entry['client_event_id'] ?? null,
            );
        }

        return $out;
    }

    /** Locate the pass — gate reads either the human pass_no or the full BCBP payload. */
    private function findPass(string $code): ?BoardingPass
    {
        return BoardingPass::query()
            ->where('pass_no', $code)
            ->orWhere('bcbp', $code)
            ->with(['paxCheckin.segment', 'paxCheckin.passenger', 'paxCheckin.seat'])
            ->first();
    }

    /** @return array{0: ScanResult, 1: bool} result + should-board */
    private function evaluate(?BoardingPass $pass, Flight $flight): array
    {
        if ($pass === null || $pass->voided_at !== null) {
            return [ScanResult::Invalid, false];
        }

        $checkin = $pass->paxCheckin;
        if ($checkin === null) {
            return [ScanResult::Invalid, false];
        }
        if ((int) $checkin->segment?->flight_id !== (int) $flight->id) {
            return [ScanResult::WrongFlight, false];
        }

        return match ($checkin->status) {
            PaxCheckinStatus::Boarded => [ScanResult::Duplicate, false],
            PaxCheckinStatus::Offloaded => [ScanResult::Offloaded, false],
            PaxCheckinStatus::CheckedIn => [ScanResult::Ok, true],
            default => [ScanResult::Invalid, false],
        };
    }

    /** Conditional flip checked_in→boarded — a second gate can't double-board. */
    private function markBoarded(?PaxCheckin $checkin): void
    {
        if ($checkin === null) {
            return;
        }

        $boarded = PaxCheckin::query()
            ->where('id', $checkin->id)
            ->where('status', PaxCheckinStatus::CheckedIn->value)
            ->update([
                'status' => PaxCheckinStatus::Boarded->value,
                'boarded_at' => now('UTC'),
            ]) === 1;

        if ($boarded) {
            // coupon consumed
            $checkin->segment?->booking?->tickets()
                ->where('booking_passenger_id', $checkin->booking_passenger_id)
                ->whereHas('coupons', fn ($q) => $q
                    ->where('booking_segment_id', $checkin->booking_segment_id)
                    ->where('status', CouponStatus::Open->value))
                ->get()
                ->each(fn ($t) => $t->coupons()
                    ->where('booking_segment_id', $checkin->booking_segment_id)
                    ->where('status', CouponStatus::Open->value)
                    ->update(['status' => CouponStatus::Flown->value]));

            $flight = $checkin->segment?->flight;
            if ($flight !== null) {
                $recon = $this->checkins->reconciliation($flight);
                CheckinUpdated::dispatch($flight->id, $flight->company_id, $recon['checked_in'], $recon['boarded']);
            }
        }
    }

    /** @return array{result: ScanResult, scan: BoardingScan, passenger: ?string, seat: ?string} */
    private function payload(BoardingScan $scan, ?BoardingPass $pass): array
    {
        $checkin = $pass?->paxCheckin;

        return [
            'result' => $scan->result,
            'scan' => $scan,
            'passenger' => $checkin?->passenger === null ? null
                : trim($checkin->passenger->first_name.' '.$checkin->passenger->last_name),
            'seat' => $checkin?->seat?->seatNumber(),
        ];
    }
}
