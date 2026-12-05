<?php

use App\Models\Destination;
use Database\Seeders\DestinationSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\getJson;

beforeEach(function (): void {
    seedIdentity();
    test()->seed(MasterDataSeeder::class);
    Artisan::call('airports:import', ['path' => database_path('data/airports.csv')]);
    test()->seed(DestinationSeeder::class);
});

test('public destinations list returns only published', function (): void {
    Destination::factory()->published()->create();
    Destination::factory()->create(['published' => false]);

    $res = getJson('/api/v1/destinations')->assertOk();
    $names = collect($res->json('data'))->pluck('name');
    foreach (Destination::where('published', false)->pluck('name') as $hidden) {
        expect($names)->not->toContain($hidden);
    }
    expect(count($res->json('data')))->toBeGreaterThan(10);
});

test('public destination show by slug, 404 for unpublished', function (): void {
    getJson('/api/v1/destinations/juba')->assertOk()
        ->assertJsonPath('data.slug', 'juba')
        ->assertJsonPath('data.published', true)
        ->assertJsonPath('data.airport.iata_code', 'JUB');

    Destination::factory()->create(['slug' => 'secret-city', 'published' => false]);
    getJson('/api/v1/destinations/secret-city')->assertNotFound();
});

test('public destinations are unauthenticated', function (): void {
    getJson('/api/v1/destinations')->assertOk();
});
