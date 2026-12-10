<?php

use App\Models\Aircraft;
use App\Models\AircraftType;
use App\Models\Airport;
use App\Models\City;
use App\Models\Country;
use App\Models\Flight;
use App\Models\Route;
use App\Models\SeatMapSeat;
use App\Models\SeatMapTemplate;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

function flAirport(string $iata, string $tz = 'Africa/Juba'): Airport
{
    $country = Country::factory()->create([
        'iso2' => substr($iata, 0, 2), 'iso3' => $iata, 'name' => $iata.'land',
    ]);
    $city = City::factory()->create(['country_id' => $country->id]);

    return Airport::factory()->create([
        'city_id' => $city->id,
        'iata_code' => $iata, 'icao_code' => 'F'.$iata,
        'name' => $iata.' Airport', 'municipality' => $iata, 'timezone' => $tz,
    ]);
}

function flRoute(int $companyId, Airport $o, Airport $d): Route
{
    return Route::factory()->create([
        'company_id' => $companyId,
        'origin_airport_id' => $o->id,
        'destination_airport_id' => $d->id,
    ]);
}

function activeTemplateWithSeats(AircraftType $type, ?int $companyId = null): SeatMapTemplate
{
    $t = SeatMapTemplate::factory()->create([
        'aircraft_type_id' => $type->id, 'version' => 1, 'status' => 'active',
        'company_id' => $companyId,
    ]);
    SeatMapSeat::factory()->count(3)->sequence(
        ['row_number' => 1, 'column_index' => 1, 'seat_letter' => 'A'],
        ['row_number' => 1, 'column_index' => 2, 'seat_letter' => 'B'],
        ['row_number' => 1, 'column_index' => 3, 'seat_letter' => 'C'],
    )->create([
        'seat_map_template_id' => $t->id, 'kind' => 'seat',
        'cabin' => 'economy', 'seat_type' => 'regular',
    ]);

    return $t;
}

test('conflicts endpoint flags aircraft overlap and type mismatch', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $type738 = AircraftType::factory()->create(['iata_code' => '738']);
    $typeE95 = AircraftType::factory()->create(['iata_code' => 'E95']);
    $jub = flAirport('JUB');
    $nbo = flAirport('NBO', 'Africa/Nairobi');
    $route = flRoute($company->id, $jub, $nbo);
    $ac = Aircraft::factory()->create([
        'company_id' => $company->id, 'aircraft_type_id' => $typeE95->id,
        'status' => 'active',
    ]);
    actingAs(superAdmin(), 'sanctum');
    $hdr = ['X-Company-Id' => (string) $company->id];

    $f1 = Flight::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $typeE95->id, 'aircraft_id' => $ac->id,
        'flight_number' => 'SK700', 'flight_date' => '2026-08-10',
        'dep_at_utc' => '2026-08-10 08:00:00', 'arr_at_utc' => '2026-08-10 10:00:00',
    ]);
    // overlapping second flight on the same aircraft
    $f2 = Flight::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $typeE95->id, 'aircraft_id' => $ac->id,
        'flight_number' => 'SK701', 'flight_date' => '2026-08-10',
        'dep_at_utc' => '2026-08-10 09:00:00', 'arr_at_utc' => '2026-08-10 11:00:00',
    ]);
    // type-mismatched assignment
    $f3 = Flight::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $type738->id, 'aircraft_id' => $ac->id,
        'flight_number' => 'SK702', 'flight_date' => '2026-08-11',
        'dep_at_utc' => '2026-08-11 08:00:00', 'arr_at_utc' => '2026-08-11 10:00:00',
    ]);

    getJson("/api/v1/admin/flights/{$f2->id}/conflicts", $hdr)->assertOk()
        ->assertJson(fn ($json) => $json->where(
            'data.conflicts', fn ($cs) => collect($cs)->contains('code', 'AIRCRAFT_OVERLAP'),
        ));
    getJson("/api/v1/admin/flights/{$f3->id}/conflicts", $hdr)->assertOk()
        ->assertJson(fn ($json) => $json->where(
            'data.conflicts', fn ($cs) => collect($cs)->contains('code', 'AIRCRAFT_TYPE_MISMATCH'),
        ));
});

test('publish copies the seat map into flight_seats and inventory', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $type = AircraftType::factory()->create();
    $template = activeTemplateWithSeats($type);
    $jub = flAirport('JUB');
    $nbo = flAirport('NBO');
    $route = flRoute($company->id, $jub, $nbo);
    $ac = Aircraft::factory()->create([
        'company_id' => $company->id, 'aircraft_type_id' => $type->id,
        'seat_map_template_id' => $template->id, 'status' => 'active',
    ]);
    actingAs(superAdmin(), 'sanctum');
    $hdr = ['X-Company-Id' => (string) $company->id];

    $flight = Flight::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $type->id, 'aircraft_id' => $ac->id,
        'flight_number' => 'SK800', 'flight_date' => '2026-09-01',
        'dep_at_utc' => '2026-09-01 08:00:00', 'arr_at_utc' => '2026-09-01 10:00:00',
    ]);

    postJson("/api/v1/admin/flights/{$flight->id}/publish", [], $hdr)->assertOk();

    $flight->refresh();
    expect($flight->published_at)->not->toBeNull()
        ->and($flight->seat_map_template_id)->toBe($template->id);
    expect($flight->seats()->count())->toBe(3);
    expect($flight->inventory()->where('cabin', 'economy')->firstOrFail()->authorized)->toBe(3);

    // second publish rejected
    postJson("/api/v1/admin/flights/{$flight->id}/publish", [], $hdr)
        ->assertUnprocessable();

    // seats listing exposes the copied map
    getJson("/api/v1/admin/flights/{$flight->id}/seats", $hdr)->assertOk()
        ->assertJsonCount(3, 'data');
});

test('publish falls back to the aircraft type active template', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $type = AircraftType::factory()->create();
    $template = activeTemplateWithSeats($type, $company->id);
    $route = flRoute($company->id, flAirport('JUB'), flAirport('NBO'));
    $ac = Aircraft::factory()->create([
        'company_id' => $company->id, 'aircraft_type_id' => $type->id,
        'seat_map_template_id' => null, 'status' => 'active',
    ]);
    actingAs(superAdmin(), 'sanctum');
    $hdr = ['X-Company-Id' => (string) $company->id];

    $flight = Flight::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $type->id, 'aircraft_id' => $ac->id,
        'flight_number' => 'SK830', 'flight_date' => '2026-09-07',
        'dep_at_utc' => '2026-09-07 08:00:00', 'arr_at_utc' => '2026-09-07 10:00:00',
    ]);

    postJson("/api/v1/admin/flights/{$flight->id}/publish", [], $hdr)->assertOk();

    expect($flight->fresh()->seat_map_template_id)->toBe($template->id);
    expect($flight->seats()->count())->toBe(3);
});

test('publish refuses flights with error conflicts', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $type = AircraftType::factory()->create();
    $template = activeTemplateWithSeats($type);
    $route = flRoute($company->id, flAirport('JUB'), flAirport('NBO'));
    $ac = Aircraft::factory()->create([
        'company_id' => $company->id, 'aircraft_type_id' => $type->id,
        'seat_map_template_id' => $template->id, 'status' => 'active',
    ]);
    actingAs(superAdmin(), 'sanctum');
    $hdr = ['X-Company-Id' => (string) $company->id];

    Flight::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $type->id, 'aircraft_id' => $ac->id,
        'flight_number' => 'SK810', 'flight_date' => '2026-09-02',
        'dep_at_utc' => '2026-09-02 08:00:00', 'arr_at_utc' => '2026-09-02 10:00:00',
    ]);
    $overlap = Flight::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $type->id, 'aircraft_id' => $ac->id,
        'flight_number' => 'SK811', 'flight_date' => '2026-09-02',
        'dep_at_utc' => '2026-09-02 09:00:00', 'arr_at_utc' => '2026-09-02 11:00:00',
    ]);

    postJson("/api/v1/admin/flights/{$overlap->id}/publish", [], $hdr)
        ->assertUnprocessable()
        ->assertJson(fn ($json) => $json->where(
            'error.details.fields.conflicts', fn ($msgs) => collect($msgs)->contains(
                fn ($m) => str_contains($m, 'Overlaps SK810'),
            ),
        ));
});

test('status transitions are recorded and invalid jumps rejected', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $type = AircraftType::factory()->create();
    $route = flRoute($company->id, flAirport('JUB'), flAirport('NBO'));
    actingAs(superAdmin(), 'sanctum');
    $hdr = ['X-Company-Id' => (string) $company->id];

    $flight = Flight::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $type->id,
        'flight_number' => 'SK820', 'flight_date' => '2026-09-05',
        'dep_at_utc' => '2026-09-05 08:00:00', 'arr_at_utc' => '2026-09-05 10:00:00',
        'status' => 'scheduled',
    ]);

    postJson("/api/v1/admin/flights/{$flight->id}/status", [
        'status' => 'delayed', 'reason' => 'late inbound',
    ], $hdr)->assertOk()->assertJsonPath('data.status', 'delayed');

    postJson("/api/v1/admin/flights/{$flight->id}/status", [
        'status' => 'departed',
    ], $hdr)->assertOk()->assertJsonPath('data.status', 'departed');

    // departed → scheduled is not a valid transition
    postJson("/api/v1/admin/flights/{$flight->id}/status", [
        'status' => 'scheduled',
    ], $hdr)->assertUnprocessable();

    expect($flight->statusEvents()->count())->toBeGreaterThanOrEqual(2);
});

test('public timetable returns only published scheduled flights', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $type = AircraftType::factory()->create();
    $route = flRoute($company->id, flAirport('JUB'), flAirport('NBO'));

    Flight::factory()->published()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $type->id, 'flight_number' => 'SK900',
        'flight_date' => '2026-10-01',
        'dep_at_utc' => '2026-10-01 08:00:00', 'arr_at_utc' => '2026-10-01 10:00:00',
        'status' => 'scheduled',
    ]);
    Flight::factory()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'aircraft_type_id' => $type->id, 'flight_number' => 'SK901',
        'flight_date' => '2026-10-01',
        'dep_at_utc' => '2026-10-01 12:00:00', 'arr_at_utc' => '2026-10-01 14:00:00',
        'status' => 'scheduled', 'published_at' => null,
    ]);

    getJson('/api/v1/timetable?from=2026-10-01&to=2026-10-02')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.flight_number', 'SK900');
});
