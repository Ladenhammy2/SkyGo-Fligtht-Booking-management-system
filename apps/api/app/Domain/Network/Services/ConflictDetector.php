<?php

declare(strict_types=1);

namespace App\Domain\Network\Services;

use App\Domain\Fleet\Enums\AircraftStatus;
use App\Domain\Network\Enums\FlightStatus;
use App\Models\Flight;
use App\Models\Schedule;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pre-publish (and pre-assign) conflict report for a flight.
 *
 * @phpstan-type Conflict array{code: string, severity: 'error'|'warning', message: string}
 */
final class ConflictDetector
{
    public const DEFAULT_TURNAROUND_MINUTES = 45;

    /**
     * @return list<array{code: string, severity: string, message: string}>
     */
    public function check(Flight $flight): array
    {
        $conflicts = [];
        $flight->loadMissing(['route.origin', 'route.destination', 'aircraft.aircraftType', 'schedule', 'aircraftType']);
        $route = $flight->route;

        if ($flight->aircraft_id !== null) {
            $conflicts = array_merge($conflicts, $this->aircraftConflicts($flight));
        }

        // Same company + flight number on the same date (the unique key is
        // enforced at insert time; this surfaces it during reassignment).
        $numberClash = Flight::query()
            ->withoutGlobalScopes()
            ->where('company_id', $flight->company_id)
            ->where('flight_number', $flight->flight_number)
            ->whereDate('flight_date', $flight->flight_date)
            ->whereKeyNot($flight->id)
            ->exists();
        if ($numberClash) {
            $conflicts[] = [
                'code' => 'FLIGHT_NUMBER_CONFLICT',
                'severity' => 'error',
                'message' => "Another {$flight->flight_number} already exists on {$flight->flight_date->toDateString()}.",
            ];
        }

        if ($flight->aircraft?->aircraft_type_id !== null
            && $flight->aircraft->aircraft_type_id !== $flight->aircraft_type_id) {
            $wantType = $flight->aircraftType->iata_code ?? 'the required type';
            $conflicts[] = [
                'code' => 'AIRCRAFT_TYPE_MISMATCH',
                'severity' => 'error',
                'message' => "Aircraft {$flight->aircraft->registration} is a "
                    .($flight->aircraft->aircraftType->iata_code ?? 'different type')
                    .", not {$wantType}.",
            ];
        }

        if ($flight->aircraft?->status !== null
            && $flight->aircraft->status !== AircraftStatus::Active) {
            $conflicts[] = [
                'code' => 'AIRCRAFT_NOT_ACTIVE',
                'severity' => 'warning',
                'message' => "Aircraft {$flight->aircraft->registration} is {$flight->aircraft->status->value}.",
            ];
        }

        foreach ([['dep_gate', $route?->origin], ['arr_gate', $route?->destination]] as [$field, $airport]) {
            $gate = $flight->{$field};
            if ($gate !== null && $airport !== null && is_array($airport->gates) && $airport->gates !== []
                && ! in_array($gate, $airport->gates, true)) {
                $conflicts[] = [
                    'code' => 'GATE_NOT_FOUND',
                    'severity' => 'warning',
                    'message' => "Gate {$gate} is not on {$airport->iata_code}'s gate list.",
                ];
            }
        }

        return $conflicts;
    }

    /**
     * @return list<array{code: string, severity: string, message: string}>
     */
    private function aircraftConflicts(Flight $flight): array
    {
        $conflicts = [];
        $turnaround = self::DEFAULT_TURNAROUND_MINUTES;
        $schedule = $flight->getRelation('schedule');
        if ($schedule instanceof Schedule) {
            $turnaround = $schedule->turnaround_minutes;
        }

        // Overlap: another flight on the same aircraft whose window
        // (dep - turnaround → arr + turnaround) intersects this one.
        $bufferedDep = $flight->dep_at_utc->copy()->subMinutes($turnaround);
        $bufferedArr = $flight->arr_at_utc->copy()->addMinutes($turnaround);

        $overlaps = Flight::query()
            ->withoutGlobalScopes()
            ->where('aircraft_id', $flight->aircraft_id)
            ->whereKeyNot($flight->id)
            ->whereNotIn('status', [FlightStatus::Cancelled])
            ->where(function (Builder $q) use ($bufferedDep, $bufferedArr): void {
                $q->where('dep_at_utc', '<', $bufferedArr)
                    ->where('arr_at_utc', '>', $bufferedDep);
            })
            ->orderBy('dep_at_utc')
            ->get(['id', 'flight_number', 'flight_date', 'dep_at_utc', 'arr_at_utc']);

        foreach ($overlaps as $other) {
            $conflicts[] = [
                'code' => 'AIRCRAFT_OVERLAP',
                'severity' => 'error',
                'message' => "Overlaps {$other->flight_number} "
                    ."({$other->dep_at_utc->toDateTimeString()}–{$other->arr_at_utc->toDateTimeString()} UTC, "
                    ."incl. {$turnaround} min turnaround).",
            ];
        }

        // Location continuity: the aircraft's most recent arrival before
        // this departure must be at this flight's origin.
        $previous = Flight::query()
            ->withoutGlobalScopes()
            ->where('aircraft_id', $flight->aircraft_id)
            ->whereKeyNot($flight->id)
            ->whereNotIn('status', [FlightStatus::Cancelled])
            ->where('arr_at_utc', '<=', $flight->dep_at_utc)
            ->with('route')
            ->orderByDesc('arr_at_utc')
            ->first();

        $prevDestId = $previous?->route?->destination_airport_id;
        if ($prevDestId !== null && $prevDestId !== $flight->route?->origin_airport_id) {
            $prevIata = $previous->route?->destination->iata_code ?? 'another airport';
            $originIata = $flight->route?->origin->iata_code ?? '—';
            $conflicts[] = [
                'code' => 'LOCATION_MISMATCH',
                'severity' => 'warning',
                'message' => "Aircraft's last arrival is at {$prevIata} "
                    ."({$previous->flight_number}), but this flight departs {$originIata}.",
            ];
        }

        return $conflicts;
    }

    /**
     * True when the report contains at least one error-severity conflict.
     *
     * @param  list<array{code: string, severity: string, message: string}>  $conflicts
     */
    public function hasErrors(array $conflicts): bool
    {
        return collect($conflicts)->contains('severity', 'error');
    }
}
