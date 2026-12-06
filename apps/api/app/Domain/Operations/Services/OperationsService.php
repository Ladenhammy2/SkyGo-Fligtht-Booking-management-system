<?php

declare(strict_types=1);

namespace App\Domain\Operations\Services;

use App\Domain\Network\Enums\FlightStatus;
use App\Domain\Operations\Enums\DisruptionKind;
use App\Domain\Operations\Events\FlightStatusChanged;
use App\Models\Disruption;
use App\Models\Flight;
use App\Models\FlightStatusEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Flight status transitions + the disruption trigger: a cancellation or
 * a delay past the configured threshold opens a disruption case and
 * sweeps affected bookings in. Every transition is an atomic flip with
 * a history row, then broadcast.
 */
class OperationsService
{
    public function __construct(
        private readonly DisruptionService $disruptions,
    ) {}

    /**
     * @return array{0: Flight, 1: ?Disruption}
     */
    public function setStatus(Flight $flight, FlightStatus $to, ?string $reason = null, ?int $delayMinutes = null, ?User $actor = null): array
    {
        $from = $flight->status;
        if (! in_array($to, $from->transitions(), true)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot transition {$from->value} → {$to->value}."],
            ]);
        }

        $disruption = null;
        DB::transaction(function () use ($flight, $from, $to, $reason, $delayMinutes, $actor, &$disruption): void {
            // atomic flip — a concurrent status change loses its claim
            $flipped = $flight->newQuery()
                ->whereKey($flight->getKey())
                ->where('status', $from->value)
                ->update(['status' => $to->value]);
            if ($flipped === 0) {
                throw ValidationException::withMessages([
                    'status' => ['Flight status changed concurrently — refresh and retry.'],
                ]);
            }
            $flight->refresh();

            if ($to === FlightStatus::Delayed && $delayMinutes !== null && $delayMinutes > 0) {
                $flight->update([
                    'est_dep_at_utc' => $flight->dep_at_utc->copy()->addMinutes($delayMinutes),
                    'est_arr_at_utc' => $flight->arr_at_utc->copy()->addMinutes($delayMinutes),
                ]);
            }

            FlightStatusEvent::query()->create([
                'flight_id' => $flight->id,
                'from_status' => $from->value,
                'to_status' => $to->value,
                'reason' => $reason,
                'user_id' => $actor?->id,
            ]);

            $threshold = (int) config('operations.delay_threshold_minutes', 120);
            if ($to === FlightStatus::Cancelled) {
                $disruption = $this->disruptions->open($flight, DisruptionKind::Cancel, $reason, null, $actor);
            } elseif ($to === FlightStatus::Delayed && $delayMinutes !== null && $delayMinutes >= $threshold) {
                $disruption = $this->disruptions->open($flight, DisruptionKind::Delay, $reason, $delayMinutes, $actor);
            }
        });

        FlightStatusChanged::dispatch(
            $flight->id, $flight->company_id,
            (string) $flight->flight_number, $from->value, $to->value,
        );

        return [$flight->refresh(), $disruption];
    }
}
