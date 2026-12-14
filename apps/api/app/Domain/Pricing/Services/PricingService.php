<?php

namespace App\Domain\Pricing\Services;

use App\Domain\Booking\Enums\PaxType;
use App\Domain\Pricing\Enums\DiscountAppliesTo;
use App\Domain\Pricing\Enums\Measure;
use App\Domain\Pricing\Enums\TaxScope;
use App\Domain\Pricing\Enums\TripType;
use App\Models\BookingClass;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\Fare;
use App\Models\Flight;
use App\Models\PriceQuote;
use App\Models\PromoCode;
use App\Models\Setting;
use App\Models\TaxRule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Deterministic quote engine.
 *
 * Rounding rule (explicit, tested): every money line is an integer in the
 * quote currency's minor units. Percentage-derived amounts are computed
 * per line and rounded HALF-UP to the minor unit once; the total is the
 * plain sum of already-rounded lines — never re-rounded. FX converts
 * minor units × rate, rounded half-up.
 *
 * A quote is persisted and immutable: `quote_key` = sha256 of canonical
 * inputs, so a retry returns the identical row.
 */
class PricingService
{
    /**
     * @param  list<int>  $flightIds
     * @param  array<string, int>  $pax
     */
    public function quote(
        array $flightIds,
        array $pax,
        ?string $promoCode = null,
        ?int $bookingClassId = null,
    ): PriceQuote {
        [$adt, $chd, $inf, $legs, $companyId, $trip] = $this->resolveLegs($flightIds, $pax);
        $flightIds = array_values(array_map('intval', $legs->pluck('id')->all()));
        $quoteKey = $this->quoteKey($companyId, $flightIds, $pax, $promoCode, $bookingClassId);

        // Idempotent under concurrency — the unique key wins; losers read.
        $existing = PriceQuote::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)->where('quote_key', $quoteKey)->first();
        if ($existing !== null) {
            if (! $existing->isExpired()) {
                return $existing;
            }
            // expired quotes are reissued as a fresh row — never mutated
            $existing->delete();
        }

        $computed = $this->compute($legs, $adt, $chd, $inf, $trip, $bookingClassId, $promoCode, $companyId);

        try {
            return PriceQuote::query()->withoutGlobalScopes()
                ->create($computed + [
                    'company_id' => $companyId,
                    'quote_key' => $quoteKey,
                    'expires_at' => now('UTC')
                        ->addMinutes((int) Setting::get('pricing.quote_ttl_minutes', 15, $companyId)),
                ]);
        } catch (QueryException $e) {
            // lost the insert race — the unique key wins; read the winner
            if (str_contains($e->getMessage(), '1062')) {
                $winner = PriceQuote::query()->withoutGlobalScopes()
                    ->where('company_id', $companyId)->where('quote_key', $quoteKey)->first();
                if ($winner !== null && ! $winner->isExpired()) {
                    return $winner;
                }
            }
            throw $e;
        }
    }

    /**
     * Non-persisting quote — search-grid pricing. Identical math to
     * quote(), no PriceQuote row written. Caller-side caching applies.
     *
     * @param  list<int>  $flightIds
     * @param  array<string, int>  $pax
     * @return array<string, mixed>
     */
    public function preview(array $flightIds, array $pax, ?int $bookingClassId = null): array
    {
        [$adt, $chd, $inf, $legs, $companyId, $trip] = $this->resolveLegs($flightIds, $pax);

        return $this->compute($legs, $adt, $chd, $inf, $trip, $bookingClassId, null, $companyId);
    }

    /**
     * @param  list<int>  $flightIds
     * @param  array<string, int>  $pax
     * @return array{0: int, 1: int, 2: int, 3: Collection<int, Flight>, 4: int, 5: TripType}
     */
    private function resolveLegs(array $flightIds, array $pax): array
    {
        [$adt, $chd, $inf] = [
            (int) ($pax[PaxType::ADT->value] ?? 0),
            (int) ($pax[PaxType::CHD->value] ?? 0),
            (int) ($pax[PaxType::INF->value] ?? 0),
        ];
        $this->guardPax($adt, $chd, $inf);

        /** @var Collection<int, Flight> $flights */
        $flights = Flight::query()->withoutGlobalScopes()
            ->with(['route'])
            ->whereIn('id', $flightIds)
            ->orderBy('dep_at_utc')
            ->get()
            ->keyBy('id');
        abort_unless($flights->count() === count($flightIds), 422, 'Unknown flight.');
        $firstFlight = $flights->first();
        abort_unless($firstFlight !== null, 422, 'Unknown flight.');
        $companyId = (int) $firstFlight->company_id;
        abort_unless(
            $flights->every(fn (Flight $f): bool => (int) $f->company_id === $companyId),
            422, 'All legs must belong to the same company.'
        );
        $legs = collect($flightIds)->map(fn (int $id): Flight => $flights[$id]);
        $trip = count($flightIds) === 2 ? TripType::RoundTrip : TripType::OneWay;

        return [$adt, $chd, $inf, $legs, $companyId, $trip];
    }

    /**
     * @param  Collection<int, Flight>  $legs
     * @return array<string, mixed>
     */
    private function compute(
        Collection $legs, int $adt, int $chd, int $inf,
        TripType $trip, ?int $classId, ?string $promoCode, int $companyId,
    ): array {
        /** @var array<string, int> $pax */
        $pax = [PaxType::ADT->value => $adt, PaxType::CHD->value => $chd, PaxType::INF->value => $inf];
        $totalPax = $adt + $chd + $inf;

        // ---- resolve fares -------------------------------------------------
        // One booking class for the whole journey: cheapest class that prices
        // every leg for every pax type in the mix.
        $class = $this->pickClass($legs, $pax, $trip, $classId, $companyId);
        $baseLines = [];
        $fareIds = [];
        $currency = null;

        $legList = $legs->values();
        foreach ($pax as $typeKey => $qty) {
            $type = PaxType::from($typeKey);
            if ($qty === 0) {
                continue;
            }
            // plan[i] prices leg i; a round-trip fare appears once and covers
            // the whole journey (no return-leg entry).
            $plan = $this->farePlan($legs, $type, $trip, $class);
            if ($plan === null) {
                throw ValidationException::withMessages([
                    'fare' => ["No applicable fare for {$type->value} on this journey."],
                ]);
            }
            foreach ($plan as $i => $fare) {
                $leg = $legList[$i];
                $currency ??= $fare->currency_code;
                abort_unless($fare->currency_code === $currency, 422,
                    'Mixed currencies across legs are not quotable.');
                // a journey-covering RT fare prices every leg it spans
                foreach ($fare->trip_type === TripType::RoundTrip ? $legList : [$leg] as $covered) {
                    $fareIds[$type->value][$covered->id] = $fare->id;
                }
                $baseLines[] = [
                    'type' => 'base',
                    'pax_type' => $type->value,
                    'flight_id' => $leg->id,
                    'qty' => $qty,
                    'unit_minor' => $fare->amount_minor,
                    'amount_minor' => $qty * $fare->amount_minor,
                    'fare_id' => $fare->id,
                ];
            }
        }
        /** @var non-empty-string $currency */
        $precision = $this->precision($currency);
        $baseMinor = array_sum(array_column($baseLines, 'amount_minor'));

        // ---- taxes ----------------------------------------------------------
        $taxLines = [];
        foreach (TaxRule::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)->where('status', 'active')
            ->orderBy('sort_order')->orderBy('id')->get() as $rule) {
            $amount = match ($rule->scope) {
                TaxScope::PerBooking => $this->taxAmount($rule, $baseMinor, 1, $currency, $precision),
                TaxScope::PerPax => $this->taxAmount($rule, $baseMinor, $totalPax, $currency, $precision),
                TaxScope::PerSegment => $this->taxAmount($rule, $baseMinor, $totalPax * $legs->count(), $currency, $precision),
            };
            $taxLines[] = [
                'type' => 'tax',
                'code' => $rule->code,
                'name' => $rule->name,
                'scope' => $rule->scope->value,
                'amount_minor' => $amount,
            ];
        }
        $taxesMinor = array_sum(array_column($taxLines, 'amount_minor'));

        // ---- promo / discount ------------------------------------------------
        $discountLines = [];
        $discountMinor = 0;
        $promo = $this->resolvePromo($promoCode, $companyId);
        $discountModel = $promo?->discount;
        if ($promo !== null && $discountModel !== null) {
            $d = $discountModel;
            $basis = $d->applies_to === DiscountAppliesTo::Total
                ? $baseMinor + $taxesMinor : $baseMinor;
            $discountMinor = min($basis, $d->type === Measure::Percent
                ? $this->pct($basis, (int) $d->rate_bp, $precision)
                : $this->convert((int) $d->amount_minor, $d->currency_code, $currency, $precision));
            $discountLines[] = [
                'type' => 'discount',
                'code' => $promo->code,
                'name' => $d->name,
                'applies_to' => $d->applies_to->value,
                'amount_minor' => $discountMinor,
            ];
        }

        return [
            'currency_code' => $currency,
            'base_minor' => $baseMinor,
            'taxes_minor' => $taxesMinor,
            'discount_minor' => $discountMinor,
            'total_minor' => $baseMinor + $taxesMinor - $discountMinor,
            'pax' => [
                'ADT' => $adt, 'CHD' => $chd, 'INF' => $inf,
            ],
            'legs' => $legs->map(fn (Flight $l): array => [
                'flight_id' => $l->id,
                'route_id' => $l->route_id,
                'trip_type' => $trip->value,
                'fare_ids' => array_map(
                    fn (array $byLeg): ?int => $byLeg[$l->id] ?? null,
                    $fareIds,
                ),
            ])->values()->all(),
            'lines' => [
                'items' => array_merge($baseLines, $taxLines, $discountLines),
                'booking_class' => [
                    'id' => $class->id, 'code' => $class->code,
                    'name' => $class->name, 'cabin' => $class->cabin->value,
                    'rules' => $class->rules,
                ],
                'rounding' => 'line-level half-up to minor unit; total = sum of rounded lines',
            ],
            'promo_code_id' => $promo?->id,
        ];
    }

    /**
     * Cheapest booking class that can price every pax type on every leg.
     *
     * @param  Collection<int, Flight>  $legs
     * @param  array<string, int>  $pax
     */
    private function pickClass(
        Collection $legs, array $pax, TripType $trip, ?int $classId, int $companyId,
    ): BookingClass {
        $classes = BookingClass::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)->where('status', 'active')
            ->when($classId !== null, fn ($q) => $q->whereKey($classId))
            ->with(['fares' => fn ($q) => $q->where('status', 'active')])
            ->get();

        $best = null;
        $bestPrice = PHP_INT_MAX;
        foreach ($classes as $class) {
            $total = 0;
            $covers = true;
            foreach ($pax as $typeKey => $qty) {
                if ($qty === 0) {
                    continue;
                }
                $plan = $this->farePlan($legs, PaxType::from($typeKey), $trip, $class);
                if ($plan === null) {
                    $covers = false;
                    break;
                }
                foreach ($plan as $fare) {
                    $total += $fare->amount_minor * $qty;
                }
            }
            if ($covers && $total < $bestPrice) {
                $best = $class;
                $bestPrice = $total;
            }
        }

        if ($best === null) {
            throw ValidationException::withMessages([
                'booking_class' => ['No booking class prices every leg for this pax mix.'],
            ]);
        }

        return $best;
    }

    /**
     * Per-pax-type fare plan aligned to legs: [outbound fare, return fare?].
     * On a round trip an RT fare covers the whole journey (plan has one
     * entry); otherwise each leg carries its own one-way fare. Null when
     * the class cannot cover the journey for this pax type.
     *
     * @param  Collection<int, Flight>  $legs
     * @return list<Fare>|null
     */
    private function farePlan(Collection $legs, PaxType $type, TripType $trip, BookingClass $class): ?array
    {
        $legList = $legs->values();
        $outLeg = $legList->first();
        if ($outLeg === null) {
            return null;
        }
        $outFare = $this->resolveFare($outLeg, $type, $trip, $class);
        if ($outFare === null) {
            return null;
        }
        if ($trip === TripType::RoundTrip && $outFare->trip_type === TripType::RoundTrip) {
            return [$outFare];
        }
        $plan = [$outFare];
        foreach ($legList->skip(1) as $leg) {
            $f = $this->resolveFare($leg, $type, TripType::OneWay, $class);
            if ($f === null) {
                return null;
            }
            $plan[] = $f;
        }

        return $plan;
    }

    private function resolveFare(
        Flight $leg, PaxType $type, TripType $trip, BookingClass $class,
    ): ?Fare {
        $wants = $trip === TripType::RoundTrip
            ? [TripType::RoundTrip, TripType::OneWay]
            : [TripType::OneWay];
        $valid = $class->fares
            ->where('route_id', $leg->route_id)
            ->where('pax_type', $type)
            ->filter(fn (Fare $f): bool => in_array($f->trip_type, $wants, true)
                && $f->travel_from->lte($leg->flight_date)
                && $f->travel_to->gte($leg->flight_date));
        foreach ($wants as $want) {
            $hit = $valid->where('trip_type', $want)->sortBy('amount_minor')->first();
            if ($hit !== null) {
                return $hit;
            }
        }

        return null;
    }

    private function resolvePromo(?string $code, int $companyId): ?PromoCode
    {
        if ($code === null || $code === '') {
            return null;
        }
        $today = Carbon::today('UTC');
        $promo = PromoCode::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('code', strtoupper($code))
            ->where('status', 'active')
            ->whereDate('valid_from', '<=', $today)
            ->whereDate('valid_to', '>=', $today)
            ->with('discount')
            ->first();
        if ($promo === null) {
            throw ValidationException::withMessages([
                'promo_code' => ['Promo code is invalid or expired.'],
            ]);
        }
        if ($promo->max_uses !== null && $promo->uses >= $promo->max_uses) {
            throw ValidationException::withMessages([
                'promo_code' => ['Promo code is exhausted.'],
            ]);
        }
        if (! $promo->discount || $promo->discount->status !== 'active') {
            throw ValidationException::withMessages([
                'promo_code' => ['Linked discount is inactive.'],
            ]);
        }

        return $promo;
    }

    /** Fixed (converted × qty) or percent (of basis once) tax — line-rounded. */
    private function taxAmount(TaxRule $rule, int $basis, int $qty, string $currency, int $precision): int
    {
        // Percentage taxes apply once to the base, which already scales
        // with pax count and legs — scope only multiplies fixed amounts.
        if ($rule->type === Measure::Percent) {
            return $this->pct($basis, (int) $rule->rate_bp, $precision);
        }

        return $this->convert((int) $rule->amount_minor, $rule->currency_code, $currency, $precision) * $qty;
    }

    /** percentage of minor units, HALF-UP to the minor unit */
    private function pct(int $minor, int $rateBp, int $precision): int
    {
        // exact rational: minor * bp / 10000 — round half-up on remainder
        $numerator = $minor * $rateBp;

        return intdiv($numerator * 2 + 10000, 20000);
    }

    /** convert minor units between currencies via latest effective FX rate */
    private function convert(int $minor, ?string $from, string $to, int $precision): int
    {
        if ($from === null || $from === $to) {
            return $minor;
        }
        $rate = ExchangeRate::query()->withoutGlobalScopes()
            ->effectiveAt($from, $to, now('UTC')->toIso8601ZuluString())
            ->value('rate');
        abort_unless($rate !== null, 422, "No FX rate {$from}→{$to}.");

        return (int) round($minor * (float) $rate, 0);
    }

    private function precision(string $currency): int
    {
        return (int) (Currency::query()->withoutGlobalScopes()
            ->where('code', $currency)->value('precision') ?? 2);
    }

    private function guardPax(int $adt, int $chd, int $inf): void
    {
        if ($adt < 1) {
            throw ValidationException::withMessages(['pax' => ['At least one adult is required.']]);
        }
        if ($adt + $chd + $inf > 9) {
            throw ValidationException::withMessages(['pax' => ['Maximum 9 passengers per quote.']]);
        }
        if ($inf > $adt) {
            throw ValidationException::withMessages(['pax' => ['Lap infants may not exceed adults (≤1 each).']]);
        }
    }

    /**
     * @param  list<int>  $flightIds
     * @param  array<string, int>  $pax
     */
    private function quoteKey(
        int $companyId, array $flightIds, array $pax, ?string $promoCode, ?int $classId,
    ): string {
        ksort($pax);
        $ids = $flightIds;
        sort($ids);
        $json = json_encode([
            'flights' => $ids, 'pax' => $pax,
            'promo' => $promoCode !== null ? strtoupper($promoCode) : null,
            'class' => $classId,
        ]);
        if ($json === false) {
            throw new \RuntimeException('Quote key payload is not JSON-encodable.');
        }

        return hash('sha256', $json);
    }
}
