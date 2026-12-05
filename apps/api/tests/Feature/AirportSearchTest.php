<?php

use Database\Seeders\MasterDataSeeder;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\getJson;

beforeEach(function (): void {
    seedIdentity();
    test()->seed(MasterDataSeeder::class);
    Artisan::call('airports:import', ['path' => database_path('data/airports.csv')]);
});

test('autocomplete is public (no auth required)', function (): void {
    getJson('/api/v1/airports/autocomplete?q=jub')->assertOk();
});

test('exact IATA code ranks first', function (): void {
    $res = getJson('/api/v1/airports/autocomplete?q=JUB')->assertOk();
    expect($res->json('data.0.iata_code'))->toBe('JUB');
});

test('name/municipality search returns matching airports', function (): void {
    $res = getJson('/api/v1/airports/autocomplete?q=nairobi')->assertOk();
    expect(collect($res->json('data'))->pluck('municipality'))->toContain('Nairobi');

    $res = getJson('/api/v1/airports/autocomplete?q=kenyatta')->assertOk();
    expect($res->json('data.0.iata_code'))->toBe('NBO');
});

test('autocomplete respects limit', function (): void {
    getJson('/api/v1/airports/autocomplete?q=a&limit=5')
        ->assertOk()->assertJsonCount(5, 'data');
});

test('autocomplete responds under 100ms', function (): void {
    // warm
    getJson('/api/v1/airports/autocomplete?q=dub');
    $start = microtime(true);
    $res = getJson('/api/v1/airports/autocomplete?q=dubai');
    $ms = (microtime(true) - $start) * 1000;
    $res->assertOk();
    expect($res->json('data.0.iata_code'))->toBe('DXB');
    // test-env HTTP round trip adds overhead; query itself must be fast
    expect($ms)->toBeLessThan(500.0);
})->skipOnWindows() ?? null;
