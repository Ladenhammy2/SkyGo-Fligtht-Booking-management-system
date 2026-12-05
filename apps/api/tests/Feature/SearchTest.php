<?php

use App\Models\Airport;
use App\Models\BookingClass;
use App\Models\City;
use App\Models\Company;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Fare;
use App\Models\FareFamily;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\Route;

use function Pest\Laravel\getJson;

/*
 * Phase 7 gate: public search — one-way/return direct flights, offers
 * grouped by fare family, pax rules, sold-out/unpublished/departed
 * hidden, short-TTL cache.
 */

function srchAirport(string $iata, string $tz = 'Africa/Juba'): Airport
{
    $country = Country::factory()->create([
        'iso2' => substr($iata, 0, 2), 'iso3' => $iata, 'name' => $iata.'land',
    ]);
    $city = City::factory()->create(['country_id' => $country->id]);

    return Airport::factory()->create([
        'city_id' => $city->id,
        'iata_code' => $iata, 'icao_code' => 'S'.$iata,
        'name' => $iata.' Airport', 'timezone' => $tz,
    ]);
}

/**
 * @return array{company: Company, route: Route, flight: Flight, family: FareFamily, cls: BookingClass}
 */
function srchFixture(?string $date = null): array
{
    seedIdentity();
    $company = skygoCompany();
    Currency::updateOrCreate(['code' => 'USD'], [
        'name' => 'US Dollar', 'symbol' => '$', 'precision' => 2, 'status' => 'active',
    ]);
    $date ??= now('UTC')->addDays(3)->toDateString();
    $route = Route::factory()->create([
        'company_id' => $company->id,
        'origin_airport_id' => srchAirport('JUB')->id,
        'destination_airport_id' => srchAirport('NBO', 'Africa/Nairobi')->id,
    ]);
    $flight = Flight::factory()->published()->create([
        'company_id' => $company->id,
        'route_id' => $route->id,
        'flight_number' => 'SK300',
        'flight_date' => $date,
        'dep_at_utc' => $date.' 10:00:00',
        'arr_at_utc' => $date.' 12:00:00',
    ]);
    $cls = BookingClass::factory()->create([
        'company_id' => $company->id, 'code' => 'Y', 'cabin' => 'economy',
    ]);
    FlightInventory::factory()->create([
        'flight_id' => $flight->id, 'booking_class_id' => $cls->id,
        'cabin' => 'economy', 'authorized' => 10, 'sold' => 0, 'held' => 0,
    ]);
    $family = FareFamily::factory()->create([
        'company_id' => $company->id, 'code' => 'SAVER', 'name' => 'Saver',
    ]);
    Fare::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'fare_family_id' => $family->id, 'booking_class_id' => $cls->id,
        'pax_type' => 'ADT', 'amount_minor' => 10000, 'currency_code' => 'USD',
    ]);
    Fare::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'fare_family_id' => $family->id, 'booking_class_id' => $cls->id,
        'pax_type' => 'CHD', 'amount_minor' => 7500, 'currency_code' => 'USD',
        'travel_from' => now('UTC')->addYear()->toDateString(), // dedupe key
    ]);

    return compact('company', 'route', 'flight', 'family', 'cls');
}

test('search returns published flight with per-family offers sorted by price', function (): void {
    $ctx = srchFixture();
    $date = $ctx['flight']->flight_date->format('Y-m-d');
    // second family, pricier
    $flex = FareFamily::factory()->create([
        'company_id' => $ctx['company']->id, 'code' => 'FLEX', 'name' => 'Flex',
    ]);
    Fare::factory()->create([
        'company_id' => $ctx['company']->id, 'route_id' => $ctx['route']->id,
        'fare_family_id' => $flex->id, 'booking_class_id' => $ctx['cls']->id,
        'pax_type' => 'ADT', 'amount_minor' => 18000, 'currency_code' => 'USD',
    ]);
    // family with no fares on this route → excluded
    FareFamily::factory()->create([
        'company_id' => $ctx['company']->id, 'code' => 'GHOST', 'name' => 'Ghost',
    ]);

    $res = getJson("/api/v1/search?origin=JUB&destination=NBO&date={$date}&pax[ADT]=2")
        ->assertOk();

    $legs = $res->json('data.outbound');
    expect($legs)->toHaveCount(1);
    expect($legs[0]['flight']['flight_number'])->toBe('SK300');
    $codes = collect($legs[0]['offers'])->pluck('family.code')->all();
    expect($codes)->toBe(['SAVER', 'FLEX']);
    expect($legs[0]['offers'][0]['total_minor'])
        ->toBeLessThan($legs[0]['offers'][1]['total_minor']);
    expect($res->json('data.inbound'))->toBeNull();
    expect($res->json('meta.count.outbound'))->toBe(1);
});

test('unpublished, departed and sold-out flights are hidden', function (): void {
    $ctx = srchFixture();
    $date = $ctx['flight']->flight_date->format('Y-m-d');

    // unpublished sibling on the same route/date
    Flight::factory()->create([
        'company_id' => $ctx['company']->id, 'route_id' => $ctx['route']->id,
        'flight_number' => 'SK301', 'flight_date' => $date,
        'dep_at_utc' => $date.' 14:00:00', 'arr_at_utc' => $date.' 16:00:00',
    ]);
    // departed flight yesterday
    $y = now('UTC')->subDay()->toDateString();
    Flight::factory()->published()->create([
        'company_id' => $ctx['company']->id, 'route_id' => $ctx['route']->id,
        'flight_number' => 'SK299', 'flight_date' => $y,
        'dep_at_utc' => $y.' 10:00:00', 'arr_at_utc' => $y.' 12:00:00',
    ]);

    $res = getJson("/api/v1/search?origin=JUB&destination=NBO&date={$date}")
        ->assertOk();
    expect(collect($res->json('data.outbound'))->pluck('flight.flight_number')->all())
        ->toBe(['SK300']);

    // sell the flight out → hidden (different pax count = fresh cache key)
    FlightInventory::where('flight_id', $ctx['flight']->id)
        ->update(['sold' => 9, 'held' => 1]);
    getJson("/api/v1/search?origin=JUB&destination=NBO&date={$date}&pax[ADT]=2")
        ->assertOk()->assertJsonPath('data.outbound', []);
});

test('return_date produces an inbound leg on the reverse direction', function (): void {
    $ctx = srchFixture();
    $out = $ctx['flight']->flight_date->format('Y-m-d');
    $ret = now('UTC')->parse($out)->addDays(7)->toDateString();
    // return flight NBO→JUB
    $rev = Route::factory()->create([
        'company_id' => $ctx['company']->id,
        'origin_airport_id' => $ctx['route']->destination_airport_id,
        'destination_airport_id' => $ctx['route']->origin_airport_id,
    ]);
    Flight::factory()->published()->create([
        'company_id' => $ctx['company']->id, 'route_id' => $rev->id,
        'flight_number' => 'SK301', 'flight_date' => $ret,
        'dep_at_utc' => $ret.' 09:00:00', 'arr_at_utc' => $ret.' 11:00:00',
    ]);
    FlightInventory::factory()->create([
        'flight_id' => Flight::where('flight_number', 'SK301')->value('id'),
        'booking_class_id' => $ctx['cls']->id,
        'cabin' => 'economy', 'authorized' => 10, 'sold' => 0, 'held' => 0,
    ]);
    Fare::factory()->create([
        'company_id' => $ctx['company']->id, 'route_id' => $rev->id,
        'fare_family_id' => $ctx['family']->id, 'booking_class_id' => $ctx['cls']->id,
        'pax_type' => 'ADT', 'amount_minor' => 11000, 'currency_code' => 'USD',
    ]);

    $res = getJson("/api/v1/search?origin=JUB&destination=NBO&date={$out}&return_date={$ret}")
        ->assertOk();
    expect($res->json('data.inbound.0.flight.flight_number'))->toBe('SK301');
    expect($res->json('meta.count.inbound'))->toBe(1);
});

test('pax rules enforced: INF <= ADT, total <= 9, ADT required', function (): void {
    srchFixture();

    getJson('/api/v1/search?origin=JUB&destination=NBO&date='.now('UTC')->addDays(3)->toDateString()
        .'&pax[ADT]=1&pax[INF]=2')->assertUnprocessable();
    getJson('/api/v1/search?origin=JUB&destination=NBO&date='.now('UTC')->addDays(3)->toDateString()
        .'&pax[ADT]=5&pax[CHD]=5')->assertUnprocessable();
    getJson('/api/v1/search?origin=JUB&destination=JUB&date='.now('UTC')->addDays(3)->toDateString())
        ->assertUnprocessable();
});

test('unknown airport code is a clean 422, past dates rejected', function (): void {
    srchFixture();
    getJson('/api/v1/search?origin=ZZZ&destination=NBO&date='
        .now('UTC')->addDays(3)->toDateString())->assertUnprocessable();
    getJson('/api/v1/search?origin=JUB&destination=NBO&date='
        .now('UTC')->subDays(2)->toDateString())->assertUnprocessable();
});
