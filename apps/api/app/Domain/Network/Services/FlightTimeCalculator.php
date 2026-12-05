<?php

declare(strict_types=1);

namespace App\Domain\Network\Services;

use App\Models\Airport;
use App\Models\Schedule;
use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * Converts schedule local times to UTC using the airport IANA timezones.
 * Departure is local at origin; arrival is local at destination plus
 * arr_day_offset days. flight_date is the departure date at origin.
 */
final class FlightTimeCalculator
{
    /** @return array{dep_at_utc: string, arr_at_utc: string} 'Y-m-d H:i:s' UTC */
    public function resolve(Schedule $schedule, string $flightDate): array
    {
        $route = $schedule->route;
        $origin = $route?->origin;
        $destination = $route?->destination;
        if ($origin === null || $destination === null) {
            throw new \RuntimeException("Schedule {$schedule->id} route has no resolvable airports.");
        }

        $depUtc = CarbonImmutable::parse(
            "{$flightDate} {$schedule->dep_time_local}",
            $this->tz($origin),
        )->utc();

        $arrLocalDate = CarbonImmutable::parse($flightDate)
            ->addDays($schedule->arr_day_offset)
            ->toDateString();
        $arrUtc = CarbonImmutable::parse(
            "{$arrLocalDate} {$schedule->arr_time_local}",
            $this->tz($destination),
        )->utc();

        // Guard against impossible data (arrival must be after departure);
        // overnight legs land on the next UTC day even with offset 0.
        if ($arrUtc->lessThanOrEqualTo($depUtc)) {
            $arrUtc = $arrUtc->addDay();
        }

        return [
            'dep_at_utc' => $depUtc->toDateTimeString(),
            'arr_at_utc' => $arrUtc->toDateTimeString(),
        ];
    }

    private function tz(?Airport $airport): DateTimeZone
    {
        $tz = $airport?->timezone;
        try {
            return new DateTimeZone($tz !== null && $tz !== '' ? $tz : 'UTC');
        } catch (\Throwable) {
            return new DateTimeZone('UTC');
        }
    }
}
