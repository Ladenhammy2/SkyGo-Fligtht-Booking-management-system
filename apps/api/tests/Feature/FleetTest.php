<?php

use App\Models\Aircraft;
use App\Models\AircraftType;
use App\Models\Airport;
use App\Models\SeatMapTemplate;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

function seatRow(int $row, string $letters, int $aisleAfter, array $attrs = []): array
{
    $cells = [];
    foreach (str_split($letters) as $i => $letter) {
        if ($aisleAfter > 0 && $i === $aisleAfter) {
            $cells[] = [
                'row_number' => $row, 'column_index' => $i + 1,
                'kind' => 'aisle', 'seat_letter' => null,
            ];
        }
        $cells[] = array_merge([
            'row_number' => $row,
            'column_index' => $aisleAfter > 0 && $i >= $aisleAfter ? $i + 2 : $i + 1,
            'seat_letter' => $letter,
            'kind' => 'seat',
            'cabin' => 'economy',
            'seat_type' => 'regular',
        ], $attrs);
    }

    return $cells;
}

test('fleet endpoints require authentication', function (): void {
    getJson('/api/v1/admin/aircraft')->assertUnauthorized();
    getJson('/api/v1/admin/aircraft-types')->assertUnauthorized();
    getJson('/api/v1/admin/seat-map-templates')->assertUnauthorized();
});

test('fleet endpoints require fleet permission', function (): void {
    seedIdentity();
    $staff = staffUser('agent', skygoCompany());
    actingAs($staff, 'sanctum');

    getJson('/api/v1/admin/aircraft')->assertForbidden();
    postJson('/api/v1/admin/aircraft-types', [
        'iata_code' => 'ZZZ', 'manufacturer' => 'X', 'name' => 'X Type',
    ])->assertForbidden();
    getJson('/api/v1/admin/seat-map-templates')->assertForbidden();
});

test('aircraft type CRUD with uniqueness', function (): void {
    seedIdentity();
    actingAs(superAdmin(), 'sanctum');

    postJson('/api/v1/admin/aircraft-types', [
        'iata_code' => 'tst', 'icao_code' => 'tsts',
        'manufacturer' => 'Test', 'name' => 'Test 100', 'typical_seats' => 100,
    ])->assertCreated()->assertJsonPath('data.iata_code', 'TST');

    postJson('/api/v1/admin/aircraft-types', [
        'iata_code' => 'TST', 'manufacturer' => 'Other', 'name' => 'Dup',
    ])->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['iata_code']]]]);

    $res = getJson('/api/v1/admin/aircraft-types?per_page=100')->assertOk();
    expect(collect($res->json('data'))->pluck('iata_code')->all())->toContain('TST');
});

test('aircraft CRUD + company scoping', function (): void {
    seedIdentity();
    $admin = superAdmin();
    $company = skygoCompany();
    $type = AircraftType::factory()->create();
    $airport = Airport::factory()->create();

    actingAs($admin, 'sanctum');
    postJson('/api/v1/admin/aircraft', [
        'registration' => '5x-tst', 'aircraft_type_id' => $type->id,
        'base_airport_id' => $airport->id, 'operator' => 'SkyGo Airways',
    ], ['X-Company-Id' => (string) $company->id])
        ->assertCreated()->assertJsonPath('data.registration', '5X-TST');

    $aircraft = Aircraft::query()->withoutGlobalScopes()
        ->where('registration', '5X-TST')->firstOrFail();
    expect($aircraft->company_id)->toBe($company->id);

    // uniqueness of registration
    postJson('/api/v1/admin/aircraft', [
        'registration' => '5X-TST', 'aircraft_type_id' => $type->id,
    ], ['X-Company-Id' => (string) $company->id])->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['registration']]]]);
});

test('seat map template store validates the grid', function (): void {
    seedIdentity();
    actingAs(superAdmin(), 'sanctum');
    $type = AircraftType::factory()->create();

    // duplicate seat numbers rejected
    postJson('/api/v1/admin/seat-map-templates', [
        'aircraft_type_id' => $type->id, 'name' => 'Bad map',
        'seats' => [
            ['row_number' => 1, 'column_index' => 1, 'seat_letter' => 'A', 'kind' => 'seat', 'cabin' => 'economy', 'seat_type' => 'regular'],
            ['row_number' => 1, 'column_index' => 2, 'seat_letter' => 'A', 'kind' => 'seat', 'cabin' => 'economy', 'seat_type' => 'regular'],
        ],
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'SEAT_MAP_INVALID')
        ->assertJson(fn ($json) => $json->where(
            'error.details.errors', fn ($errs) => collect($errs)->contains(
                fn ($e) => str_contains($e, 'Duplicate seat number 1A'),
            ),
        ));
});

test('validator rejects bassinet on exit row and cabin out of order', function (): void {
    seedIdentity();
    actingAs(superAdmin(), 'sanctum');
    $type = AircraftType::factory()->create();

    $resp = postJson('/api/v1/admin/seat-map-templates', [
        'aircraft_type_id' => $type->id, 'name' => 'Bad exits',
        'seats' => array_merge(
            seatRow(1, 'AB', 1, ['cabin' => 'economy', 'is_exit' => true, 'is_bassinet' => true]),
            seatRow(2, 'AB', 1, ['cabin' => 'economy']),
            seatRow(3, 'AB', 1, ['cabin' => 'first']),
        ),
    ])->assertUnprocessable()->json('error.details.errors');

    expect($resp)->toContain('Row 1: bassinet seat 1A not allowed on an exit row.')
        ->and(collect($resp)->contains(fn ($e) => str_contains($e, 'front to back')))->toBeTrue();
});

test('clone creates next draft version and copies seats', function (): void {
    seedIdentity();
    $admin = superAdmin();
    actingAs($admin, 'sanctum');
    $type = AircraftType::factory()->create();

    $tpl = SeatMapTemplate::factory()->active()->create([
        'aircraft_type_id' => $type->id, 'company_id' => null, 'version' => 1,
    ]);
    $tpl->seats()->createMany(seatRow(1, 'AB', 1));

    postJson("/api/v1/admin/seat-map-templates/{$tpl->id}/clone")
        ->assertCreated()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.seats.0.seat_number', '1A');
});

test('active template is immutable and in-use template cannot be deleted', function (): void {
    seedIdentity();
    $admin = superAdmin();
    $company = skygoCompany();
    actingAs($admin, 'sanctum');

    $type = AircraftType::factory()->create();
    $tpl = SeatMapTemplate::factory()->active()->create([
        'aircraft_type_id' => $type->id, 'company_id' => $company->id,
    ]);
    $tpl->seats()->createMany(seatRow(1, 'AB', 1));

    // active => immutable
    putJson("/api/v1/admin/seat-map-templates/{$tpl->id}/seats", [
        'seats' => seatRow(1, 'ABC', 1),
    ])->assertUnprocessable()->assertJsonPath('error.code', 'TEMPLATE_ACTIVE');
    patchJson("/api/v1/admin/seat-map-templates/{$tpl->id}", ['name' => 'x'])
        ->assertUnprocessable()->assertJsonPath('error.code', 'TEMPLATE_ACTIVE');

    // assign to aircraft => in use => delete blocked
    $aircraft = Aircraft::factory()->create([
        'company_id' => $company->id, 'aircraft_type_id' => $type->id,
        'seat_map_template_id' => $tpl->id,
    ]);
    deleteJson("/api/v1/admin/seat-map-templates/{$tpl->id}")
        ->assertUnprocessable()->assertJsonPath('error.code', 'TEMPLATE_IN_USE');

    $aircraft->forceFill(['seat_map_template_id' => null])->save();
    deleteJson("/api/v1/admin/seat-map-templates/{$tpl->id}")->assertOk();
});

test('draft template: seats update, activate, then assign to aircraft', function (): void {
    seedIdentity();
    $admin = superAdmin();
    $company = skygoCompany();
    actingAs($admin, 'sanctum');
    $type = AircraftType::factory()->create();

    $tpl = SeatMapTemplate::factory()->create([
        'aircraft_type_id' => $type->id, 'company_id' => $company->id,
    ]);

    putJson("/api/v1/admin/seat-map-templates/{$tpl->id}/seats", [
        'seats' => array_merge(seatRow(1, 'AB', 1, ['cabin' => 'business', 'seat_type' => 'premium']), seatRow(2, 'ABC', 1)),
    ])->assertOk()
        ->assertJsonPath('data.cabin_totals.business', 2)
        ->assertJsonPath('data.cabin_totals.economy', 3)
        ->assertJsonPath('data.rows', 2)
        ->assertJsonPath('data.columns', 4);

    // aircraft cannot take a draft template
    postJson('/api/v1/admin/aircraft', [
        'registration' => '5X-DRF', 'aircraft_type_id' => $type->id,
        'seat_map_template_id' => $tpl->id,
    ], ['X-Company-Id' => (string) $company->id])
        ->assertUnprocessable()->assertJsonPath('error.code', 'TEMPLATE_NOT_ACTIVE');

    postJson("/api/v1/admin/seat-map-templates/{$tpl->id}/activate")
        ->assertOk()->assertJsonPath('data.status', 'active');

    postJson('/api/v1/admin/aircraft', [
        'registration' => '5X-DRF', 'aircraft_type_id' => $type->id,
        'seat_map_template_id' => $tpl->id,
    ], ['X-Company-Id' => (string) $company->id])->assertCreated();

    // now in use => edits blocked
    putJson("/api/v1/admin/seat-map-templates/{$tpl->id}/seats", [
        'seats' => seatRow(1, 'AB', 1),
    ])->assertUnprocessable()->assertJsonPath('error.code', 'TEMPLATE_IN_USE');
});

test('aircraft rejects template from a different aircraft type', function (): void {
    seedIdentity();
    actingAs(superAdmin(), 'sanctum');
    $typeA = AircraftType::factory()->create();
    $typeB = AircraftType::factory()->create();
    $tpl = SeatMapTemplate::factory()->active()->create(['aircraft_type_id' => $typeB->id]);

    postJson('/api/v1/admin/aircraft', [
        'registration' => '5X-MSH', 'aircraft_type_id' => $typeA->id,
        'seat_map_template_id' => $tpl->id,
    ], ['X-Company-Id' => (string) skygoCompany()->id])
        ->assertUnprocessable()->assertJsonPath('error.code', 'TEMPLATE_TYPE_MISMATCH');
});

test('empty grid cannot be activated', function (): void {
    seedIdentity();
    actingAs(superAdmin(), 'sanctum');
    $tpl = SeatMapTemplate::factory()->create([
        'aircraft_type_id' => AircraftType::factory(),
    ]);
    postJson("/api/v1/admin/seat-map-templates/{$tpl->id}/activate")
        ->assertUnprocessable()->assertJsonPath('error.code', 'SEAT_MAP_INVALID');
});

test('aircraft type deletion blocked while aircraft exist', function (): void {
    seedIdentity();
    actingAs(superAdmin(), 'sanctum');
    $type = AircraftType::factory()->create();
    Aircraft::factory()->create([
        'company_id' => skygoCompany()->id, 'aircraft_type_id' => $type->id,
    ]);

    deleteJson("/api/v1/admin/aircraft-types/{$type->id}")
        ->assertUnprocessable()->assertJsonPath('error.code', 'AIRCRAFT_TYPE_IN_USE');
});
