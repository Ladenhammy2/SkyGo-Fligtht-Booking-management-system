<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Services;

use App\Domain\Booking\Enums\PaxType;
use App\Models\Airport;
use App\Models\FareFamily;
use App\Models\Flight;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Public flight search → offers grouped by fare family.
 *
 * One-way or return direct flights only. Hidden: unpublished, already-
 * departed, fully sold-out flights, and families that cannot price the
 * whole pax mix. Short-TTL cache on the normalized query — never
 * authoritative (booking still goes through quote + §6 hold).
 */
final class SearchService
{
    private const CACHE_TTL_SECONDS = 15;

    /**
     * @param  array{ADT: int, CHD: int, INF: int}  $pax
     * @return array{outbound: list<array<string, mixed>>, inbound: ?list<array<string, mixed>>}
     */
    public function search(
        string $originIata,
        string $destinationIata,
        string $date,
        ?string $returnDate,
        array $pax,
        ?string $cabin = null,
    ): array {
        $key = 'search:'.md5(json_encode([
            $originIata, $destinationIata, $date, $returnDate, $pax, $cabin,
        ]) ?: '');

        return Cache::remember($key, self::CACHE_TTL_SECONDS, fn (): array => [
            'outbound' => $this->legOffers($originIata, $destinationIata, $date, $pax, $cabin),
            'inbound' => $returnDate !== null
                ? $this->legOffers($destinationIata, $originIata, $returnDate, $pax, $cabin)
                : null,
        ]);
    }

    /**
     * @param  array{ADT: int, CHD: int, INF: int}  $pax
     * @return list<array<string, mixed>>
     */
    private function legOffers(
        string $fromIata, string $toIata, string $date,
        array $pax, ?string $cabin,
    ): array {
        [$from, $to] = [
            Airport::query()->where('iata_code', strtoupper($fromIata))->first(),
            Airport::query()->where('iata_code', strtoupper($toIata))->first(),
        ];
        if ($from === null || $to === null) {
            throw ValidationException::withMessages([
                'route' => ['Unknown airport code.'],
            ]);
        }

        $day = Carbon::parse($date, 'UTC')->startOfDay();

        /** @var Collection<int, Flight> $flights */
        $flights = Flight::query()->withoutGlobalScopes()
            ->with(['route.origin.city', 'route.destination.city', 'aircraftType'])
            ->whereHas('route', fn ($q) => $q
                ->where('origin_airport_id', $from->id)
                ->where('destination_airport_id', $to->id))
            ->whereNotNull('published_at')
            ->where('flight_date', $day->toDateString())
            ->where('dep_at_utc', '>', now('UTC'))
            ->orderBy('dep_at_utc')
            ->get();

        if ($flights->isEmpty()) {
            return [];
        }

        $availableByFlight = DB::table('flight_inventory')
            ->selectRaw('flight_id, cabin, SUM(authorized - sold - held) as avail')
            ->whereIn('flight_id', $flights->pluck('id'))
            ->groupBy('flight_id', 'cabin')
            ->get()
            ->groupBy('flight_id');

        $paxTotal = $pax[PaxType::ADT->value] + $pax[PaxType::CHD->value] + $pax[PaxType::INF->value];

        $out = [];
        foreach ($flights as $flight) {
            $byCabin = $availableByFlight->get($flight->id, collect())
                ->pluck('avail', 'cabin');
            $sellable = $cabin !== null
                ? (int) ($byCabin[$cabin] ?? 0)
                : (int) $byCabin->max();

            // sold-out for the requested pax mix → hidden
            if ($sellable < $paxTotal) {
                continue;
            }

            $offers = $this->offers($flight, $pax);
            if ($offers === []) {
                continue; // no family can price this mix → not sellable
            }

            $out[] = [
                'flight' => $this->flightCard($flight),
                'offers' => $offers,
                'availability' => [
                    'by_cabin' => $byCabin->map(fn ($a) => (int) $a)->all(),
                    'sellable' => $sellable,
                ],
            ];
        }

        return $out;
    }

    /**
     * Every active fare family that prices the pax mix on this leg,
     * cheapest first.
     *
     * @param  array{ADT: int, CHD: int, INF: int}  $pax
     * @return list<array{family: array{id: int, code: string, name: string, rules: array<string, mixed>|null}, total_minor: int, currency_code: string}>
     */
    private function offers(Flight $flight, array $pax): array
    {
        $pricing = app(PricingService::class);
        $families = FareFamily::query()->withoutGlobalScopes()
            ->where('company_id', $flight->company_id)
            ->where('status', 'active')
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        // A family is only sellable when the flight carries inventory for
        // its booking class (e.g. no business class on an all-economy plane).
        $inventoryClasses = DB::table('flight_inventory')
            ->where('flight_id', $flight->id)
            ->pluck('booking_class_id')
            ->flip();

        $offers = [];
        foreach ($families as $family) {
            if ($family->booking_class_id !== null && ! $inventoryClasses->has($family->booking_class_id)) {
                continue;
            }
            try {
                $q = $pricing->preview([$flight->id], $pax, $family->id);
            } catch (ValidationException) {
                continue; // family can't price this mix → not an offer
            }
            $offers[] = [
                'family' => $q['lines']['fare_family'],
                'total_minor' => $q['total_minor'],
                'currency_code' => $q['currency_code'],
            ];
        }

        usort($offers, fn ($a, $b) => $a['total_minor'] <=> $b['total_minor']);

        return $offers;
    }

    /** @return array<string, mixed> */
    private function flightCard(Flight $flight): array
    {
        $route = $flight->route;

        return [
            'id' => $flight->id,
            'flight_number' => $flight->flight_number,
            'flight_date' => $flight->flight_date->toDateString(),
            'dep_at_utc' => $flight->dep_at_utc->toIso8601String(),
            'arr_at_utc' => $flight->arr_at_utc->toIso8601String(),
            'duration_minutes' => (int) $flight->dep_at_utc->diffInMinutes($flight->arr_at_utc),
            'origin' => [
                'iata' => $route?->origin?->iata_code,
                'city' => $route?->origin?->city?->name,
                'timezone' => $route?->origin?->timezone,
            ],
            'destination' => [
                'iata' => $route?->destination?->iata_code,
                'city' => $route?->destination?->city?->name,
                'timezone' => $route?->destination?->timezone,
            ],
            'aircraft_type' => $flight->aircraftType?->iata_code,
            'status' => $flight->status->value,
        ];
    }
}
