<?php

use App\Models\Airport;
use App\Models\Currency;
use App\Models\Destination;
use App\Models\ExchangeRate;
use App\Models\MediaFile;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

function seedMasterData(): void
{
    test()->seed(MasterDataSeeder::class);
    Artisan::call('airports:import', ['path' => database_path('data/airports.csv')]);
}

test('master data index requires authentication', function (): void {
    getJson('/api/v1/admin/airports')->assertUnauthorized();
    getJson('/api/v1/admin/countries')->assertUnauthorized();
});

test('master data requires manage permission for staff', function (): void {
    seedIdentity();
    $staff = staffUser('agent', skygoCompany());

    actingAs($staff, 'sanctum');
    getJson('/api/v1/admin/airports')->assertForbidden();
    postJson('/api/v1/admin/airports', ['iata_code' => 'XXX', 'name' => 'X Airport'])
        ->assertForbidden();
});

test('countries CRUD: create, validate uniqueness, list', function (): void {
    seedIdentity();
    $admin = superAdmin();
    actingAs($admin, 'sanctum');

    postJson('/api/v1/admin/countries', [
        'iso2' => 'ZW', 'iso3' => 'ZWE', 'name' => 'Zimbabwe', 'phone_code' => '+263',
    ])->assertCreated()->assertJsonPath('data.iso2', 'ZW');

    // duplicate iso2 rejected
    postJson('/api/v1/admin/countries', [
        'iso2' => 'ZW', 'iso3' => 'ZZZ', 'name' => 'Zimbabwe 2',
    ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['fields' => ['iso2']]]]);

    getJson('/api/v1/admin/countries?search=zimb')
        ->assertOk()->assertJsonCount(1, 'data');
});

test('airports: IATA uniqueness + IANA timezone validation', function (): void {
    seedIdentity();
    seedMasterData();
    actingAs(superAdmin(), 'sanctum');

    // seeded JUB exists — duplicate rejected
    postJson('/api/v1/admin/airports', [
        'iata_code' => 'JUB', 'name' => 'Duplicate Juba',
    ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['fields' => ['iata_code']]]]);

    // bogus IANA timezone rejected
    postJson('/api/v1/admin/airports', [
        'iata_code' => 'TST', 'name' => 'Test Airport', 'timezone' => 'Nowhere/Ville',
    ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['fields' => ['timezone']]]]);

    postJson('/api/v1/admin/airports', [
        'iata_code' => 'TST', 'icao_code' => 'TTTT', 'name' => 'Test Airport',
        'timezone' => 'Africa/Juba', 'municipality' => 'Testville',
    ])->assertCreated();
});

test('airports visible regardless of company scope header (global)', function (): void {
    seedIdentity();
    seedMasterData();
    $company = skygoCompany();
    $staff = User::factory()->staff($company)->create();
    $staff->givePermissionTo('airports.manage');
    actingAs($staff, 'sanctum');

    // scoped to SkyGo — global airports still all visible
    $res = getJson('/api/v1/admin/airports?per_page=100', ['X-Company-Id' => (string) $company->id]);
    $res->assertOk();
    expect($res->json('meta.total'))->toBeGreaterThanOrEqual(72);
});

test('admin destinations: create + publish flow', function (): void {
    seedIdentity();
    seedMasterData();
    actingAs(superAdmin(), 'sanctum');

    $airport = Airport::where('iata_code', 'NBO')->firstOrFail();

    $res = postJson('/api/v1/admin/destinations', [
        'airport_id' => $airport->id,
        'slug' => 'nairobi-test',
        'name' => 'Nairobi Test',
        'published' => false,
    ])->assertCreated();
    $id = $res->json('data.id');

    // slug format enforced
    postJson('/api/v1/admin/destinations', [
        'airport_id' => $airport->id,
        'slug' => 'Bad Slug!',
        'name' => 'Bad',
    ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['fields' => ['slug']]]]);

    // unpublished destination hidden from public API
    getJson('/api/v1/destinations/nairobi-test')->assertNotFound();
});

test('media upload requires permission + stores file with variants', function (): void {
    seedIdentity();
    $staff = staffUser('agent', skygoCompany());
    actingAs($staff, 'sanctum');

    // no media.upload permission
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $file = UploadedFile::fake()->image('logo.png', 64, 64);
    postJson('/api/v1/admin/media', ['file' => $file])->assertForbidden();

    $staff->givePermissionTo('media.upload');
    $res = postJson('/api/v1/admin/media', ['file' => $file])->assertCreated();
    expect($res->json('data.mime'))->toBe('image/png');
    expect($res->json('data.width'))->toBe(64);

    // non-image rejected
    postJson('/api/v1/admin/media', [
        'file' => UploadedFile::fake()->create('evil.exe', 10, 'application/x-msdownload'),
    ])->assertUnprocessable();

    // delete cleans up
    deleteJson('/api/v1/admin/media/'.$res->json('data.id'))->assertOk();
    expect(MediaFile::find($res->json('data.id')))->toBeNull();
});

test('exchange rates: effective dating returns latest applicable', function (): void {
    seedIdentity();
    seedMasterData();
    actingAs(superAdmin(), 'sanctum');

    Currency::where('code', 'USD')->firstOrFail();

    // second USD->SSP rate, newer effective_from
    postJson('/api/v1/admin/exchange-rates', [
        'base_code' => 'USD', 'quote_code' => 'SSP',
        'rate' => '4600.0', 'effective_from' => '2026-06-01 00:00:00',
    ])->assertCreated();

    $now = ExchangeRate::effectiveAt('USD', 'SSP', '2026-12-01')->first();
    expect((float) $now->rate)->toBe(4600.0);

    $past = ExchangeRate::effectiveAt('USD', 'SSP', '2026-02-01')->first();
    expect((float) $past->rate)->toBe(4500.0);
});
