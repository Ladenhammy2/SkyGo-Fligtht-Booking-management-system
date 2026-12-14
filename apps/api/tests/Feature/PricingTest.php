<?php

use App\Domain\Identity\Services\ApprovalService;
use App\Domain\Pricing\Services\PricingService;
use App\Models\Airport;
use App\Models\ApprovalRequest;
use App\Models\BookingClass;
use App\Models\City;
use App\Models\Company;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Discount;
use App\Models\ExchangeRate;
use App\Models\Fare;
use App\Models\Flight;
use App\Models\PriceQuote;
use App\Models\PromoCode;
use App\Models\Route;
use App\Models\TaxRule;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

use Symfony\Component\HttpKernel\Exception\HttpException;

/*
 * Phase 6 gate: ≥30 table-driven quote scenarios + quote immutability +
 * maker-checker payload execution. Runs on flight_test (MariaDB).
 */

function prcAirport(string $iata, string $tz = 'Africa/Juba'): Airport
{
    $country = Country::factory()->create([
        'iso2' => substr($iata, 0, 2), 'iso3' => $iata, 'name' => $iata.'land',
    ]);
    $city = City::factory()->create(['country_id' => $country->id]);

    return Airport::factory()->create([
        'city_id' => $city->id,
        'iata_code' => $iata, 'icao_code' => 'P'.$iata,
        'name' => $iata.' Airport', 'timezone' => $tz,
    ]);
}

/**
 * Base fixture: company, route JUB→DXB, one flight on 2027-03-10, one
 * booking class, one ADT one-way fare at 100_00 USD. Cases mutate from here.
 *
 * @return array{company: Company, route: Route, flight: Flight, cls: BookingClass}
 */
function prcFixture(string $date = '2027-03-10'): array
{
    $company = skygoCompany();
    Currency::updateOrCreate(['code' => 'USD'], [
        'name' => 'US Dollar', 'symbol' => '$', 'precision' => 2, 'status' => 'active',
    ]);
    $route = Route::factory()->create([
        'company_id' => $company->id,
        'origin_airport_id' => prcAirport('JUB')->id,
        'destination_airport_id' => prcAirport('DXB', 'Asia/Dubai')->id,
    ]);
    $flight = Flight::factory()->create([
        'company_id' => $company->id,
        'route_id' => $route->id,
        'flight_number' => 'SK101',
        'flight_date' => $date,
    ]);
    $cls = BookingClass::factory()->create([
        'company_id' => $company->id, 'code' => 'Y', 'cabin' => 'economy',
    ]);
    Fare::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'booking_class_id' => $cls->id,
        'pax_type' => 'ADT', 'amount_minor' => 10000,
    ]);

    return compact('company', 'route', 'flight', 'cls');
}

function prcFare(array $ctx, array $attrs): Fare
{
    return Fare::factory()->create(array_merge([
        'company_id' => $ctx['company']->id,
        'route_id' => $ctx['route']->id,
        'booking_class_id' => $ctx['cls']->id,
    ], $attrs));
}

function prcTax(array $ctx, array $attrs): TaxRule
{
    Currency::updateOrCreate(['code' => 'USD'], [
        'name' => 'US Dollar', 'symbol' => '$', 'precision' => 2, 'status' => 'active',
    ]);

    return TaxRule::factory()->create(array_merge([
        'company_id' => $ctx['company']->id,
    ], $attrs));
}

function prcPromo(array $ctx, array $discount = [], array $promo = []): PromoCode
{
    $d = Discount::factory()->create(array_merge([
        'company_id' => $ctx['company']->id, 'code' => 'DC'.fake()->unique()->numerify('##'),
    ], $discount));

    return PromoCode::factory()->create(array_merge([
        'company_id' => $ctx['company']->id, 'discount_id' => $d->id,
    ], $promo));
}

function prcQuote(array $ctx, array $pax = ['ADT' => 1], ?string $promo = null, ?int $classId = null, ?array $flightIds = null): PriceQuote
{
    return app(PricingService::class)->quote(
        $flightIds ?? [$ctx['flight']->id], $pax, $promo, $classId);
}

/* ------------------------------------------------------------------ */
/*  Fare selection scenarios (table-driven) */
/* ------------------------------------------------------------------ */

test('fare selection scenarios', function (callable $setup, array $pax, int $expectBase, array $opts = []): void {
    seedIdentity();
    $ctx = prcFixture();
    $resolved = $setup($ctx);

    $q = prcQuote($ctx, $pax, $opts['promo'] ?? null,
        $opts['class'] ?? (is_int($resolved) ? $resolved : null), $opts['flights'] ?? null);

    expect($q->base_minor)->toBe($expectBase);
    if (isset($opts['taxes'])) {
        expect($q->taxes_minor)->toBe($opts['taxes']);
    }
    if (isset($opts['discount'])) {
        expect($q->discount_minor)->toBe($opts['discount']);
    }
    if (isset($opts['total'])) {
        expect($q->total_minor)->toBe($opts['total']);
    }
})->with([
    'single ADT picks matching route fare' => [
        fn (array $c) => null, ['ADT' => 1], 10000,
    ],
    'two ADT multiply quantity' => [
        fn (array $c) => null, ['ADT' => 2], 20000,
    ],
    'cheapest of two overlapping fares wins' => [
        fn (array $c) => prcFare($c, [
            'pax_type' => 'ADT', 'amount_minor' => 8000,
            'travel_from' => '2027-01-01', 'travel_to' => '2027-12-31',
        ]),
        ['ADT' => 1], 8000,
    ],
    'pricier fare kept when cheaper outside window' => [
        fn (array $c) => prcFare($c, [
            'pax_type' => 'ADT', 'amount_minor' => 5000,
            'travel_from' => '2027-04-01', 'travel_to' => '2027-12-31',
        ]),
        ['ADT' => 1], 10000,
    ],
    'expired-window fare skipped' => [
        fn (array $c) => prcFare($c, [
            'pax_type' => 'ADT', 'amount_minor' => 5000,
            'travel_from' => '2025-01-01', 'travel_to' => '2026-12-31',
        ]),
        ['ADT' => 1], 10000,
    ],
    'CHD gets child fare not adult' => [
        fn (array $c) => prcFare($c, ['pax_type' => 'CHD', 'amount_minor' => 7500]),
        ['ADT' => 1, 'CHD' => 1], 17500,
    ],
    'INF rides infant fare' => [
        fn (array $c) => prcFare($c, ['pax_type' => 'INF', 'amount_minor' => 1000]),
        ['ADT' => 1, 'INF' => 1], 11000,
    ],
    'full pax mix sums each type' => [
        function (array $c): void {
            prcFare($c, ['pax_type' => 'CHD', 'amount_minor' => 7000]);
            prcFare($c, ['pax_type' => 'INF', 'amount_minor' => 1000]);
        },
        ['ADT' => 2, 'CHD' => 2, 'INF' => 1], 20000 + 14000 + 1000,
    ],
    'inactive fare ignored' => [
        fn (array $c) => prcFare($c, [
            'pax_type' => 'ADT', 'amount_minor' => 100, 'status' => 'inactive',
            'travel_from' => '2027-01-01', 'travel_to' => '2027-12-31',
        ]),
        ['ADT' => 1], 10000,
    ],
    'fare for other route not picked' => [
        function (array $c): void {
            $other = Route::factory()->create([
                'company_id' => $c['company']->id,
                'origin_airport_id' => prcAirport('NBO')->id,
                'destination_airport_id' => prcAirport('EBB')->id,
            ]);
            Fare::factory()->create([
                'company_id' => $c['company']->id, 'route_id' => $other->id,
                'booking_class_id' => $c['cls']->id,
                'pax_type' => 'ADT', 'amount_minor' => 100,
            ]);
        },
        ['ADT' => 1], 10000,
    ],
    'cheaper class covering all legs wins' => [
        function (array $c): void {
            $cls2 = BookingClass::factory()->create([
                'company_id' => $c['company']->id, 'code' => 'K',
            ]);
            Fare::factory()->create([
                'company_id' => $c['company']->id, 'route_id' => $c['route']->id,
                'booking_class_id' => $cls2->id,
                'pax_type' => 'ADT', 'amount_minor' => 9000,
            ]);
        },
        ['ADT' => 1], 9000,
    ],
    'explicit class_id forces selection even if pricier' => [
        function (array $c): int {
            $cls2 = BookingClass::factory()->create([
                'company_id' => $c['company']->id, 'code' => 'K',
            ]);
            Fare::factory()->create([
                'company_id' => $c['company']->id, 'route_id' => $c['route']->id,
                'booking_class_id' => $cls2->id,
                'pax_type' => 'ADT', 'amount_minor' => 15000,
            ]);

            return $cls2->id;
        },
        ['ADT' => 1], 15000,
    ],
]);

/* ------------------------------------------------------------------ */
/*  Tax composition scenarios */
/* ------------------------------------------------------------------ */

test('tax composition scenarios', function (callable $setup, int $expectTaxes, array $pax = ['ADT' => 1]): void {
    seedIdentity();
    $ctx = prcFixture();
    $setup($ctx);

    expect(prcQuote($ctx, $pax)->taxes_minor)->toBe($expectTaxes);
})->with([
    'fixed per_booking charged once' => [
        fn (array $c) => prcTax($c, [
            'code' => 'BK', 'scope' => 'per_booking', 'type' => 'fixed', 'amount_minor' => 1500,
        ]),
        1500,
    ],
    'fixed per_booking once regardless of pax' => [
        fn (array $c) => prcTax($c, [
            'code' => 'BK', 'scope' => 'per_booking', 'type' => 'fixed', 'amount_minor' => 1500,
        ]),
        1500, ['ADT' => 3],
    ],
    'fixed per_pax multiplies passengers' => [
        fn (array $c) => prcTax($c, [
            'code' => 'DP', 'scope' => 'per_pax', 'type' => 'fixed', 'amount_minor' => 2500,
        ]),
        7500, ['ADT' => 3],
    ],
    'fixed per_segment multiplies pax × legs' => [
        fn (array $c) => prcTax($c, [
            'code' => 'SG', 'scope' => 'per_segment', 'type' => 'fixed', 'amount_minor' => 1000,
        ]),
        2000, ['ADT' => 2],
    ],
    'percent tax on base' => [
        fn (array $c) => prcTax($c, [
            'code' => 'VAT', 'scope' => 'per_booking', 'type' => 'percent', 'rate_bp' => 1500, 'amount_minor' => null,
        ]),
        1500, // 15% of 10000
    ],
    'percent tax per_pax applies per head' => [
        fn (array $c) => prcTax($c, [
            'code' => 'VAT', 'scope' => 'per_pax', 'type' => 'percent', 'rate_bp' => 1000, 'amount_minor' => null,
        ]),
        3000, // 10% of 10000 = 1000 × 3 pax
        ['ADT' => 3],
    ],
    'multiple rules sum in sort order' => [
        function (array $c): void {
            prcTax($c, ['code' => 'A', 'scope' => 'per_booking', 'type' => 'fixed', 'amount_minor' => 500, 'sort_order' => 2]);
            prcTax($c, ['code' => 'B', 'scope' => 'per_booking', 'type' => 'fixed', 'amount_minor' => 300, 'sort_order' => 1]);
            prcTax($c, ['code' => 'C', 'scope' => 'per_booking', 'type' => 'percent', 'rate_bp' => 1000, 'amount_minor' => null, 'sort_order' => 3]);
        },
        500 + 300 + 1000,
    ],
    'inactive rule ignored' => [
        function (array $c): void {
            prcTax($c, ['code' => 'ON', 'scope' => 'per_booking', 'type' => 'fixed', 'amount_minor' => 700]);
            prcTax($c, ['code' => 'OFF', 'scope' => 'per_booking', 'type' => 'fixed', 'amount_minor' => 9999, 'status' => 'inactive']);
        },
        700,
    ],
    'other company rule never leaks' => [
        function (array $c): void {
            TaxRule::factory()->create([
                'code' => 'XX', 'scope' => 'per_booking', 'type' => 'fixed', 'amount_minor' => 9999,
            ]);
        },
        0,
    ],
    'fixed tax converted via FX' => [
        function (array $c): void {
            Currency::updateOrCreate(['code' => 'EUR'], [
                'name' => 'Euro', 'symbol' => '€', 'precision' => 2, 'status' => 'active',
            ]);
            ExchangeRate::factory()->create([
                'company_id' => $c['company']->id,
                'base_code' => 'EUR', 'quote_code' => 'USD', 'rate' => '2.00000000',
                'effective_from' => '2020-01-01', 'effective_to' => '2030-01-01',
            ]);
            prcTax($c, [
                'code' => 'FX', 'scope' => 'per_booking', 'type' => 'fixed',
                'amount_minor' => 1000, 'currency_code' => 'EUR',
            ]);
        },
        2000,
    ],
]);

/* ------------------------------------------------------------------ */
/*  Rounding scenarios (half-up, line-level) */
/* ------------------------------------------------------------------ */

test('half-up rounding on percentage lines', function (int $base, int $rateBp, int $expect): void {
    seedIdentity();
    $ctx = prcFixture();
    Fare::query()->where('route_id', $ctx['route']->id)->update(['amount_minor' => $base]);
    prcTax($ctx, [
        'code' => 'R', 'scope' => 'per_booking', 'type' => 'percent',
        'rate_bp' => $rateBp, 'amount_minor' => null,
    ]);

    $q = prcQuote($ctx);
    expect($q->taxes_minor)->toBe($expect)
        ->and($q->total_minor)->toBe($base + $expect);
})->with([
    '52.75 rounds up to 53' => [1055, 500, 53],
    '52.50 half-up to 53' => [1050, 500, 53],
    '52.49 rounds down to 52' => [1049, 500, 52],
    'exact percent unchanged' => [1000, 500, 50],
    'tiny base percent → 0' => [10, 100, 0],
    'sub-unit 0.99 rounds up to 1' => [99, 100, 1],
    'large odd base 15%' => [33333, 1500, 5000], // 4999.95 → 5000
    'bp edge 1bp on 10000' => [10000, 1, 1],
]);

/* ------------------------------------------------------------------ */
/*  Discount / promo scenarios */
/* ------------------------------------------------------------------ */

test('discount and promo scenarios', function (callable $setup, ?string $code, int $expectDiscount): void {
    seedIdentity();
    $ctx = prcFixture();
    $setup($ctx);

    expect(prcQuote($ctx, ['ADT' => 1], $code)->discount_minor)->toBe($expectDiscount);
})->with([
    'percent off base' => [
        fn (array $c) => prcPromo($c, ['type' => 'percent', 'rate_bp' => 1000, 'applies_to' => 'base'], ['code' => 'SAVE10']),
        'SAVE10', 1000,
    ],
    'percent off total incl taxes' => [
        function (array $c): void {
            prcTax($c, ['code' => 'T', 'scope' => 'per_booking', 'type' => 'fixed', 'amount_minor' => 1000]);
            prcPromo($c, ['type' => 'percent', 'rate_bp' => 1000, 'applies_to' => 'total'], ['code' => 'ALL10']);
        },
        'ALL10', 1100, // 10% of (10000 + 1000)
    ],
    'fixed discount same currency' => [
        fn (array $c) => prcPromo($c, ['type' => 'fixed', 'amount_minor' => 2500, 'rate_bp' => null, 'currency_code' => 'USD', 'applies_to' => 'base'], ['code' => 'FLAT25']),
        'FLAT25', 2500,
    ],
    'fixed discount capped at basis' => [
        fn (array $c) => prcPromo($c, ['type' => 'fixed', 'amount_minor' => 99999, 'rate_bp' => null, 'currency_code' => 'USD', 'applies_to' => 'base'], ['code' => 'HUGE']),
        'HUGE', 10000,
    ],
    'promo code case-insensitive' => [
        fn (array $c) => prcPromo($c, ['type' => 'percent', 'rate_bp' => 500, 'applies_to' => 'base'], ['code' => 'MIXED5']),
        'mixed5', 500,
    ],
]);

test('promo rejection scenarios', function (callable $setup, ?string $code, string $errorKey): void {
    seedIdentity();
    $ctx = prcFixture();
    $setup($ctx);

    prcQuote($ctx, ['ADT' => 1], $code);
})->throws(ValidationException::class)->with([
    'unknown code rejected' => [
        fn (array $c) => null, 'NOSUCH', 'promo_code',
    ],
    'expired promo rejected' => [
        fn (array $c) => prcPromo($c, [], ['code' => 'OLD', 'valid_from' => '2020-01-01', 'valid_to' => '2020-12-31']),
        'OLD', 'promo_code',
    ],
    'not-yet-valid promo rejected' => [
        fn (array $c) => prcPromo($c, [], ['code' => 'FUT', 'valid_from' => '2030-01-01', 'valid_to' => '2030-12-31']),
        'FUT', 'promo_code',
    ],
    'exhausted promo rejected' => [
        fn (array $c) => prcPromo($c, [], ['code' => 'MAXED', 'max_uses' => 5, 'uses' => 5]),
        'MAXED', 'promo_code',
    ],
    'inactive promo rejected' => [
        fn (array $c) => prcPromo($c, [], ['code' => 'DEAD', 'status' => 'inactive']),
        'DEAD', 'promo_code',
    ],
    'inactive linked discount rejected' => [
        fn (array $c) => prcPromo($c, ['status' => 'inactive'], ['code' => 'INACTD']),
        'INACTD', 'promo_code',
    ],
]);

/* ------------------------------------------------------------------ */
/*  Pax + journey validation */
/* ------------------------------------------------------------------ */

test('pax and journey guards', function (callable $setup, array $pax, ?array $flightIds, string $message): void {
    seedIdentity();
    $ctx = prcFixture();
    $extra = $setup($ctx);

    prcQuote($ctx, $pax, null, null, $flightIds ?? $extra);
})->throws(ValidationException::class)->with([
    'zero adults rejected' => [
        fn (array $c) => null, ['ADT' => 0, 'CHD' => 1], null, 'x',
    ],
    'ten passengers rejected' => [
        fn (array $c) => null, ['ADT' => 9, 'CHD' => 1], null, 'x',
    ],
    'infants may not exceed adults' => [
        fn (array $c) => null, ['ADT' => 1, 'INF' => 2], null, 'x',
    ],
    'no fare for pax type fails class coverage' => [
        fn (array $c) => null, ['ADT' => 1, 'CHD' => 1], null, 'x', // no CHD fare exists
    ],
]);

test('unknown flight id aborts 422', function (): void {
    seedIdentity();
    prcFixture();

    app(PricingService::class)->quote([999999], ['ADT' => 1]);
})->throws(HttpException::class);

test('multi-company legs rejected', function (): void {
    seedIdentity();
    $ctx = prcFixture();
    $other = Company::factory()->create();
    $otherRoute = Route::factory()->create([
        'company_id' => $other->id,
        'origin_airport_id' => prcAirport('AAA')->id,
        'destination_airport_id' => prcAirport('BBB')->id,
    ]);
    $f2 = Flight::factory()->create([
        'company_id' => $other->id, 'route_id' => $otherRoute->id,
    ]);

    app(PricingService::class)->quote([$ctx['flight']->id, $f2->id], ['ADT' => 1]);
})->throws(HttpException::class);

test('round-trip fare charged once covering both legs', function (): void {
    seedIdentity();
    $ctx = prcFixture('2027-03-10');
    $ret = Flight::factory()->create([
        'company_id' => $ctx['company']->id,
        'route_id' => $ctx['route']->id,
        'flight_number' => 'SK102',
        'flight_date' => '2027-03-17',
        'dep_at_utc' => '2027-03-17 08:00', 'arr_at_utc' => '2027-03-17 10:30',
    ]);
    prcFare($ctx, ['pax_type' => 'ADT', 'trip_type' => 'round_trip', 'amount_minor' => 18000]);

    $q = prcQuote($ctx, ['ADT' => 1], null, null, [$ctx['flight']->id, $ret->id]);

    // RT fare (18000) beats 2× OW (20000); charged once, both legs priced
    expect($q->base_minor)->toBe(18000)
        ->and($q->legs)->toHaveCount(2)
        ->and(collect($q->lines['items'])->where('type', 'base'))->toHaveCount(1);
});

test('round trip falls back to two one-ways when no RT fare', function (): void {
    seedIdentity();
    $ctx = prcFixture('2027-03-10');
    $ret = Flight::factory()->create([
        'company_id' => $ctx['company']->id,
        'route_id' => $ctx['route']->id,
        'flight_number' => 'SK102',
        'flight_date' => '2027-03-17',
        'dep_at_utc' => '2027-03-17 08:00', 'arr_at_utc' => '2027-03-17 10:30',
    ]);

    $q = prcQuote($ctx, ['ADT' => 1], null, null, [$ctx['flight']->id, $ret->id]);

    expect($q->base_minor)->toBe(20000)
        ->and(collect($q->lines['items'])->where('type', 'base'))->toHaveCount(2);
});

/* ------------------------------------------------------------------ */
/*  Immutability + expiry */
/* ------------------------------------------------------------------ */

test('same inputs return the identical persisted quote row', function (): void {
    seedIdentity();
    $ctx = prcFixture();
    prcFare($ctx, ['pax_type' => 'CHD', 'amount_minor' => 7500]);

    $a = prcQuote($ctx, ['ADT' => 2, 'CHD' => 1]);
    $b = prcQuote($ctx, ['ADT' => 2, 'CHD' => 1]);

    expect($b->id)->toBe($a->id)
        ->and($b->quote_key)->toBe($a->quote_key)
        ->and(PriceQuote::query()->withoutGlobalScopes()
            ->where('company_id', $ctx['company']->id)->count())->toBe(1);
});

test('pax order in request does not change the quote key', function (): void {
    seedIdentity();
    $ctx = prcFixture();
    prcFare($ctx, ['pax_type' => 'CHD', 'amount_minor' => 7500]);

    $a = prcQuote($ctx, ['ADT' => 1, 'CHD' => 1]);
    $b = prcQuote($ctx, ['CHD' => 1, 'ADT' => 1]);

    expect($b->id)->toBe($a->id);
});

test('different inputs produce different quote rows', function (): void {
    seedIdentity();
    $ctx = prcFixture();

    $a = prcQuote($ctx, ['ADT' => 1]);
    $b = prcQuote($ctx, ['ADT' => 2]);

    expect($b->id)->not->toBe($a->id)
        ->and($b->quote_key)->not->toBe($a->quote_key);
});

test('expired quote is replaced by a fresh row, never mutated', function (): void {
    seedIdentity();
    $ctx = prcFixture();

    $a = prcQuote($ctx);
    $aId = $a->id;

    Carbon::setTestNow(now('UTC')->addMinutes(60));
    $b = prcQuote($ctx);

    expect($b->id)->not->toBe($aId)
        ->and(PriceQuote::query()->withoutGlobalScopes()->find($aId))->toBeNull()
        ->and(PriceQuote::query()->withoutGlobalScopes()
            ->where('company_id', $ctx['company']->id)->count())->toBe(1);

    Carbon::setTestNow();
});

test('quote carries expiry from settings ttl', function (): void {
    seedIdentity();
    $ctx = prcFixture();

    $q = prcQuote($ctx);

    expect($q->isExpired())->toBeFalse()
        ->and($q->expires_at)->not->toBeNull();
});

/* ------------------------------------------------------------------ */
/*  Public HTTP endpoints */
/* ------------------------------------------------------------------ */

test('public quote endpoint returns persisted quote shape', function (): void {
    seedIdentity();
    $ctx = prcFixture();

    postJson('/api/v1/pricing/quote', [
        'flight_ids' => [$ctx['flight']->id],
        'pax' => ['ADT' => 2],
    ])->assertCreated()
        ->assertJsonPath('data.currency_code', 'USD')
        ->assertJsonPath('data.base_minor', 20000)
        ->assertJsonPath('data.pax.ADT', 2)
        ->assertJsonStructure(['data' => ['lines', 'legs', 'expires_at', 'expired']]);
});

test('quote endpoint validates input', function (): void {
    seedIdentity();

    postJson('/api/v1/pricing/quote', ['flight_ids' => [], 'pax' => []])
        ->assertUnprocessable();
});

test('price calendar returns daily minima for days with flights', function (): void {
    seedIdentity();
    $ctx = prcFixture();

    getJson("/api/v1/pricing/calendar?route_id={$ctx['route']->id}&month=2027-03")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.date', '2027-03-10')
        ->assertJsonPath('data.0.amount_minor', 10000)
        ->assertJsonPath('data.0.currency_code', 'USD');
});

test('price matrix returns per-class grid rows', function (): void {
    seedIdentity();
    $ctx = prcFixture();

    getJson("/api/v1/pricing/matrix?route_id={$ctx['route']->id}&date=2027-03-10")
        ->assertOk()
        ->assertJsonPath('data.route_id', $ctx['route']->id)
        ->assertJsonStructure(['data' => ['classes']]);
});

test('admin pricing endpoints require authentication', function (): void {
    getJson('/api/v1/admin/fares')->assertUnauthorized();
    getJson('/api/v1/admin/tax-rules')->assertUnauthorized();
    getJson('/api/v1/admin/promo-codes')->assertUnauthorized();
    getJson('/api/v1/admin/ancillaries')->assertUnauthorized();
});

/* ------------------------------------------------------------------ */
/*  Maker-checker */
/* ------------------------------------------------------------------ */

test('maker cannot resolve their own staged request', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $hdr = ['X-Company-Id' => (string) $company->id];
    $maker = staffUser('manager', $company);
    actingAs($maker, 'sanctum');

    Currency::updateOrCreate(['code' => 'USD'], [
        'name' => 'US Dollar', 'symbol' => '$', 'precision' => 2, 'status' => 'active',
    ]);
    $route = Route::factory()->create([
        'company_id' => $company->id,
        'origin_airport_id' => prcAirport('JUB')->id,
        'destination_airport_id' => prcAirport('DXB', 'Asia/Dubai')->id,
    ]);
    $cls = BookingClass::factory()->create([
        'company_id' => $company->id, 'code' => 'Y', 'cabin' => 'economy',
    ]);
    $resp = postJson('/api/v1/admin/fares', [
        'route_id' => $route->id, 'booking_class_id' => $cls->id,
        'pax_type' => 'ADT', 'trip_type' => 'one_way',
        'currency_code' => 'USD', 'amount_minor' => 10000,
        'travel_from' => '2027-01-01', 'travel_to' => '2027-12-31',
    ], $hdr)->assertStatus(202);

    expect(Fare::query()->withoutGlobalScopes()->where('route_id', $route->id)->exists())->toBeFalse();
    $approval = ApprovalRequest::query()->latest('id')->firstOrFail();
    expect($approval->action)->toBe('pricing.fare.upsert');

    // maker cannot resolve own request — domain guard (service level)
    app(ApprovalService::class)
        ->approve($approval, $maker);
})->throws(ValidationException::class, 'Maker-checker');

test('fare create staged then applied on approval', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $hdr = ['X-Company-Id' => (string) $company->id];
    actingAs(staffUser('manager', $company), 'sanctum');

    Currency::updateOrCreate(['code' => 'USD'], [
        'name' => 'US Dollar', 'symbol' => '$', 'precision' => 2, 'status' => 'active',
    ]);
    $route = Route::factory()->create([
        'company_id' => $company->id,
        'origin_airport_id' => prcAirport('JUB')->id,
        'destination_airport_id' => prcAirport('DXB', 'Asia/Dubai')->id,
    ]);
    $cls = BookingClass::factory()->create([
        'company_id' => $company->id, 'code' => 'Y', 'cabin' => 'economy',
    ]);
    postJson('/api/v1/admin/fares', [
        'route_id' => $route->id, 'booking_class_id' => $cls->id,
        'pax_type' => 'ADT', 'trip_type' => 'one_way',
        'currency_code' => 'USD', 'amount_minor' => 10000,
        'travel_from' => '2027-01-01', 'travel_to' => '2027-12-31',
    ], $hdr)->assertStatus(202);

    $approval = ApprovalRequest::query()->latest('id')->firstOrFail();
    expect(Fare::query()->withoutGlobalScopes()->where('route_id', $route->id)->exists())->toBeFalse();

    // a different user with approvals.act resolves it → listener applies payload
    actingAs(staffUser('finance', $company), 'sanctum');
    postJson("/api/v1/approvals/{$approval->id}/approve", [], $hdr)->assertOk();

    expect(Fare::query()->withoutGlobalScopes()
        ->where('company_id', $company->id)->where('route_id', $route->id)->exists())->toBeTrue();
});

test('tax rule update staged then applied on approval', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $hdr = ['X-Company-Id' => (string) $company->id];
    $rule = prcTax(['company' => $company], [
        'code' => 'UPD', 'scope' => 'per_booking', 'type' => 'fixed', 'amount_minor' => 500,
    ]);

    actingAs(staffUser('manager', $company), 'sanctum');
    putJson("/api/v1/admin/tax-rules/{$rule->id}", [
        'code' => 'UPD', 'name' => 'Updated tax',
        'scope' => 'per_booking', 'type' => 'fixed', 'amount_minor' => 900,
    ], $hdr)->assertStatus(202);

    expect($rule->fresh()->amount_minor)->toBe(500); // unchanged until approved

    actingAs(staffUser('finance', $company), 'sanctum');
    $approval = ApprovalRequest::query()->latest('id')->firstOrFail();
    postJson("/api/v1/approvals/{$approval->id}/approve", [], $hdr)->assertOk();

    expect($rule->fresh()->amount_minor)->toBe(900);
});

test('fare bulk upsert staged then applied on approval', function (): void {
    seedIdentity();
    $ctx = prcFixture();
    $hdr = ['X-Company-Id' => (string) $ctx['company']->id];

    actingAs(staffUser('manager', $ctx['company']), 'sanctum');
    postJson('/api/v1/admin/fares/bulk', [
        'route_ids' => [$ctx['route']->id],
        'booking_class_id' => $ctx['cls']->id,
        'pax_type' => 'CHD', 'trip_type' => 'one_way',
        'currency_code' => 'USD', 'amount_minor' => 6500,
        'travel_from' => '2027-01-01', 'travel_to' => '2027-12-31',
    ], $hdr)->assertStatus(202);

    expect(Fare::query()->withoutGlobalScopes()->where('pax_type', 'CHD')->exists())->toBeFalse();

    actingAs(staffUser('finance', $ctx['company']), 'sanctum');
    $approval = ApprovalRequest::query()->latest('id')->firstOrFail();
    postJson("/api/v1/approvals/{$approval->id}/approve", [], $hdr)->assertOk();

    expect(Fare::query()->withoutGlobalScopes()
        ->where('pax_type', 'CHD')->where('amount_minor', 6500)->exists())->toBeTrue();
});
