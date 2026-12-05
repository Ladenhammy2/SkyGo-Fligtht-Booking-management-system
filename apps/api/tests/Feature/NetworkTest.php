<?php

use App\Models\AircraftType;
use App\Models\Airport;
use App\Models\City;
use App\Models\Country;
use App\Models\Flight;
use App\Models\Route;
use App\Models\Schedule;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

function netAirport(string $iata, string $tz = 'Africa/Juba'): Airport
{
    $country = Country::factory()->create([
        'iso2' => substr($iata, 0, 2), 'iso3' => $iata, 'name' => $iata.'land',
    ]);
    $city = City::factory()->create(['country_id' => $country->id]);

    return Airport::factory()->create([
        'city_id' => $city->id,
        'iata_code' => $iata, 'icao_code' => 'T'.$iata,
        'name' => $iata.' Airport', 'municipality' => $iata, 'timezone' => $tz,
    ]);
}

function netRoute(int $companyId, Airport $o, Airport $d): Route
{
    return Route::factory()->create([
        'company_id' => $companyId,
        'origin_airport_id' => $o->id,
        'destination_airport_id' => $d->id,
    ]);
}

test('network endpoints require authentication', function (): void {
    getJson('/api/v1/admin/routes')->assertUnauthorized();
    getJson('/api/v1/admin/schedules')->assertUnauthorized();
    getJson('/api/v1/admin/flights')->assertUnauthorized();
});

test('route CRUD with company-scoped uniqueness', function (): void {
    seedIdentity();
    $admin = superAdmin();
    $company = skygoCompany();
    $o = netAirport('ABC');
    $d = netAirport('DEF');
    $hdr = ['X-Company-Id' => (string) $company->id];

    actingAs($admin, 'sanctum');
    postJson('/api/v1/admin/routes', [
        'origin_airport_id' => $o->id, 'destination_airport_id' => $d->id,
        'distance_nm' => 400,
    ], $hdr)->assertCreated()
        ->assertJsonPath('data.origin.iata_code', 'ABC')
        ->assertJsonPath('data.destination.iata_code', 'DEF');

    // same OD pair in same company → 422
    postJson('/api/v1/admin/routes', [
        'origin_airport_id' => $o->id, 'destination_airport_id' => $d->id,
    ], $hdr)->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['origin_airport_id']]]]);

    // reversed pair is fine
    postJson('/api/v1/admin/routes', [
        'origin_airport_id' => $d->id, 'destination_airport_id' => $o->id,
    ], $hdr)->assertCreated();
});

test('schedule store validates flight number uniqueness + time fields', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $type = AircraftType::factory()->create();
    $route = netRoute($company->id, netAirport('AAA'), netAirport('BBB'));
    $hdr = ['X-Company-Id' => (string) $company->id];
    actingAs(superAdmin(), 'sanctum');

    postJson('/api/v1/admin/schedules', [
        'route_id' => $route->id, 'aircraft_type_id' => $type->id,
        'flight_number' => 'sk900', 'days_of_week' => [1, 3],
        'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31',
        'dep_time_local' => '10:00', 'arr_time_local' => '12:00',
        'arr_day_offset' => 0,
    ], $hdr)->assertCreated()->assertJsonPath('data.flight_number', 'SK900');

    postJson('/api/v1/admin/schedules', [
        'route_id' => $route->id, 'aircraft_type_id' => $type->id,
        'flight_number' => 'SK900', 'days_of_week' => [2],
        'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31',
        'dep_time_local' => '10:00', 'arr_time_local' => '12:00',
        'arr_day_offset' => 0,
    ], $hdr)->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['flight_number']]]]);

    postJson('/api/v1/admin/schedules', [
        'route_id' => $route->id, 'aircraft_type_id' => $type->id,
        'flight_number' => 'SK901', 'days_of_week' => [9],
        'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31',
        'dep_time_local' => '10:00', 'arr_time_local' => '12:00',
        'arr_day_offset' => 0,
    ], $hdr)->assertUnprocessable();
});

test('schedule generation resolves local times to UTC across timezones', function (): void {
    seedIdentity();
    $company = skygoCompany();
    // JUB UTC+2 → DXB UTC+4, overnight
    $jub = netAirport('JUB', 'Africa/Juba');
    $dxb = netAirport('DXB', 'Asia/Dubai');
    $route = netRoute($company->id, $jub, $dxb);
    $type = AircraftType::factory()->create();
    actingAs(superAdmin(), 'sanctum');

    $schedule = Schedule::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $type->id, 'flight_number' => 'SK501',
        'days_of_week' => [1, 2, 3, 4, 5, 6, 7],
        'valid_from' => '2026-01-01', 'valid_to' => '2027-12-31',
        'dep_time_local' => '22:00', 'arr_time_local' => '05:30',
        'arr_day_offset' => 1, 'status' => 'active',
    ]);

    $resp = postJson("/api/v1/admin/schedules/{$schedule->id}/generate", [
        'from' => '2026-06-01', 'to' => '2026-06-03',
    ], ['X-Company-Id' => (string) $company->id]);
    $resp->assertOk()->assertJsonPath('data.created', 3);

    $flight = Flight::withoutGlobalScopes()->where('flight_number', 'SK501')
        ->whereDate('flight_date', '2026-06-01')->firstOrFail();
    // 22:00 CAT (UTC+2) = 20:00Z ; 05:30 GST (UTC+4) next day = 01:30Z +1
    expect($flight->dep_at_utc->toDateTimeString())->toBe('2026-06-01 20:00:00')
        ->and($flight->arr_at_utc->toDateTimeString())->toBe('2026-06-02 01:30:00');
});

test('generation is idempotent and never clobbers manual flights', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $route = netRoute($company->id, netAirport('CCC'), netAirport('DDD'));
    $type = AircraftType::factory()->create();
    $hdr = ['X-Company-Id' => (string) $company->id];
    actingAs(superAdmin(), 'sanctum');

    $schedule = Schedule::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $type->id, 'flight_number' => 'SK100',
        'days_of_week' => [1, 2, 3, 4, 5, 6, 7],
        'valid_from' => '2026-01-01', 'valid_to' => '2027-12-31',
        'dep_time_local' => '09:00', 'arr_time_local' => '10:00',
        'arr_day_offset' => 0, 'status' => 'active',
    ]);

    // manual flight with same number+date (schedule_id NULL)
    Flight::factory()->manual()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'flight_number' => 'SK100', 'flight_date' => '2026-07-01',
        'dep_at_utc' => '2026-07-01 07:00:00', 'arr_at_utc' => '2026-07-01 08:00:00',
    ]);

    postJson("/api/v1/admin/schedules/{$schedule->id}/generate", [
        'from' => '2026-07-01', 'to' => '2026-07-03',
    ], $hdr)->assertOk()->assertJsonPath('data.created', 2);

    // second run — nothing new
    postJson("/api/v1/admin/schedules/{$schedule->id}/generate", [
        'from' => '2026-07-01', 'to' => '2026-07-03',
    ], $hdr)->assertOk()->assertJsonPath('data.created', 0);

    // manual flight untouched (still has no schedule_id)
    $manual = Flight::withoutGlobalScopes()->where('flight_number', 'SK100')
        ->whereDate('flight_date', '2026-07-01')->firstOrFail();
    expect($manual->schedule_id)->toBeNull();
});
