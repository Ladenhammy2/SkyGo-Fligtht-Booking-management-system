<?php

use App\Domain\Inventory\Actions\ExpireHolds;
use App\Domain\Inventory\Actions\ReserveInventory;
use App\Domain\Inventory\Services\InventoryService;
use App\Models\AircraftType;
use App\Models\Airport;
use App\Models\ApprovalRequest;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\FlightSeat;
use App\Models\Hold;
use App\Models\PaymentException;
use App\Models\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

function invFlight(int $companyId): Flight
{
    $type = AircraftType::factory()->create();
    $route = Route::factory()->create([
        'company_id' => $companyId,
        'origin_airport_id' => Airport::factory()->create()->id,
        'destination_airport_id' => Airport::factory()->create()->id,
    ]);

    return Flight::factory()->published()->create([
        'company_id' => $companyId, 'route_id' => $route->id,
        'aircraft_type_id' => $type->id,
        'flight_number' => 'SK'.fake()->unique()->numberBetween(1000, 9999),
        'flight_date' => '2026-11-01',
        'dep_at_utc' => '2026-11-01 08:00:00',
        'arr_at_utc' => '2026-11-01 10:00:00',
        'status' => 'scheduled',
    ]);
}

/**
 * Spawn $n real OS processes of tests/Support/inv_worker.php — true
 * parallel contention; InnoDB row locks serialize the conditional
 * UPDATEs. Fixtures come from a `setup` worker so they COMMIT and are
 * visible to every sibling (RefreshDatabase rows would not be).
 *
 * @param  list<string>  $args
 * @return array{codes: list<int>, out: list<string>}
 */
function parallelWorkers(int $n, array $args): array
{
    $worker = base_path('tests/Support/inv_worker.php');
    $procs = [];
    foreach (range(1, $n) as $i) {
        $procs[] = proc_open(
            array_merge([PHP_BINARY, $worker], $args),
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            base_path(), // inherit env — phpunit.xml already exports flight_test
        );
        $procs[count($procs) - 1] = [$procs[count($procs) - 1], $pipes[1], $pipes[2]];
        fclose($pipes[0]);
    }
    $out = [];
    $codes = [];
    foreach ($procs as [$proc, $stdout, $stderr]) {
        $out[] = stream_get_contents($stdout);
        fclose($stdout);
        stream_get_contents($stderr);
        fclose($stderr);
        $codes[] = proc_close($proc);
    }

    return ['codes' => $codes, 'out' => $out];
}

/** @return array{out: string, code: int} */
function worker(array $args): array
{
    $r = parallelWorkers(1, $args);

    return ['out' => $r['out'][0] ?? '', 'code' => $r['codes'][0] ?? 2];
}

function contentionFixture(): array
{
    $r = worker(['setup']);
    $f = json_decode($r['out'], true);
    expect($r['code'])->toBe(0)->and($f)->toHaveKeys(['flight_id', 'route_id', 'company_id']);

    return $f;
}

afterEach(function (): void {
    if (isset($this->contentionFixture)) {
        worker(['cleanup', 'b64:'.base64_encode(json_encode($this->contentionFixture))]);
        unset($this->contentionFixture);
    }
});

test('50 parallel attempts on last-1 inventory: exactly one winner, no negatives', function (): void {
    $f = $this->contentionFixture = contentionFixture();
    $inv = FlightInventory::factory()->create([
        'flight_id' => $f['flight_id'], 'cabin' => 'economy',
        'authorized' => 1, 'sold' => 0, 'held' => 0,
    ]);
    DB::commit(); // must COMMIT — workers can't see this transaction
    DB::beginTransaction();

    $r = parallelWorkers(50, ['reserve-inv', (string) $inv->id, '1']);

    expect(collect($r['codes'])->filter(fn ($c) => $c === 0)->count())->toBe(1)
        ->and(collect($r['codes'])->filter(fn ($c) => $c === 1)->count())->toBe(49);

    $inv->refresh();
    expect($inv->held)->toBe(1)->and($inv->available)->toBe(0);
})->group('concurrency');

test('50 parallel attempts on the same seat: exactly one holder', function (): void {
    $f = $this->contentionFixture = contentionFixture();
    $seat = FlightSeat::factory()->create([
        'flight_id' => $f['flight_id'], 'kind' => 'seat', 'status' => 'available',
        'row_number' => 1, 'column_index' => 1, 'seat_letter' => 'A', 'cabin' => 'economy',
    ]);
    DB::commit();
    DB::beginTransaction();

    $r = parallelWorkers(50, ['reserve-seat', (string) $seat->id]);

    expect(collect($r['codes'])->filter(fn ($c) => $c === 0)->count())->toBe(1);
    expect($seat->refresh()->status->value)->toBe('held');
})->group('concurrency');

test('parallel expiry workers each release their claimed holds exactly once', function (): void {
    $f = $this->contentionFixture = contentionFixture();
    $inv = FlightInventory::factory()->create([
        'flight_id' => $f['flight_id'], 'cabin' => 'economy',
        'authorized' => 100, 'sold' => 0, 'held' => 0,
    ]);
    DB::commit();

    $seeded = worker(['seed-holds', 'b64:'.base64_encode(json_encode([
        'flight_id' => $f['flight_id'], 'inventory_id' => $inv->id,
        'n' => 20, 'qty' => 2,
    ]))]);
    $holdIds = json_decode($seeded['out'], true)['hold_ids'] ?? [];
    expect($holdIds)->toHaveCount(20);

    // three expiry workers racing the same batch
    $r = parallelWorkers(3, ['expire', '50']);

    expect(collect($r['codes'])->every(fn ($c) => $c === 0))->toBeTrue();
    $expired = collect($r['out'])->sum(fn ($o) => (int) (json_decode($o, true)['expired'] ?? 0));
    expect($expired)->toBeGreaterThanOrEqual(20);
    expect(Hold::whereIn('id', $holdIds)->where('status', 'expired')->count())->toBe(20);
    // each hold released exactly once — held back to 0, never -40
    expect($inv->refresh()->held)->toBe(0);

    DB::beginTransaction();
})->group('concurrency');

test('hold → confirm → double-confirm is a no-op', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $flight = invFlight($company->id);
    $inv = FlightInventory::factory()->create([
        'flight_id' => $flight->id, 'cabin' => 'economy',
        'authorized' => 10, 'sold' => 0, 'held' => 0,
    ]);
    actingAs(superAdmin(), 'sanctum');
    $hdr = ['X-Company-Id' => (string) $company->id];

    $hold = postJson("/api/v1/admin/flights/{$flight->id}/holds", [
        'lines' => [['flight_inventory_id' => $inv->id, 'qty' => 3]],
        'reference' => 'REF-1',
    ], $hdr)->assertCreated()->json('data.id');

    // idempotent retry — same reference returns same hold
    postJson("/api/v1/admin/flights/{$flight->id}/holds", [
        'lines' => [['flight_inventory_id' => $inv->id, 'qty' => 3]],
        'reference' => 'REF-1',
    ], $hdr)->assertCreated()->assertJsonPath('data.id', $hold);
    expect($inv->refresh()->held)->toBe(3);

    postJson("/api/v1/admin/holds/{$hold}/confirm", [], $hdr)->assertOk();
    expect($inv->refresh()->sold)->toBe(3)->and($inv->held)->toBe(0);

    // double confirm → no-op 200
    postJson("/api/v1/admin/holds/{$hold}/confirm", [], $hdr)->assertOk();
    expect($inv->refresh()->sold)->toBe(3);
});

test('expired hold + late payment → re-acquire or unfulfilled queue', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $flight = invFlight($company->id);
    $inv = FlightInventory::factory()->create([
        'flight_id' => $flight->id, 'cabin' => 'economy',
        'authorized' => 5, 'sold' => 0, 'held' => 0,
    ]);
    $svc = app(InventoryService::class);
    actingAs(superAdmin(), 'sanctum');
    $hdr = ['X-Company-Id' => (string) $company->id];

    $hold = $svc->createHold($flight, [['flight_inventory_id' => $inv->id, 'qty' => 5]], [], null, 'LATE-1');
    $hold->forceFill(['expires_at' => now()->subMinute()])->save();
    app(ExpireHolds::class)->run();
    expect($hold->refresh()->status->value)->toBe('expired');

    // capacity still there → re-acquire succeeds
    postJson("/api/v1/admin/holds/{$hold->id}/payment-received", [], $hdr)
        ->assertOk()->assertJsonPath('data.fulfilled', true);
    expect($inv->refresh()->sold)->toBe(5);

    // second flight: capacity gone → queued exception
    $flight2 = invFlight($company->id);
    $inv2 = FlightInventory::factory()->create([
        'flight_id' => $flight2->id, 'cabin' => 'economy',
        'authorized' => 1, 'sold' => 0, 'held' => 0,
    ]);
    $h2 = $svc->createHold($flight2, [['flight_inventory_id' => $inv2->id, 'qty' => 1]], [], null, 'LATE-2');
    $h2->forceFill(['expires_at' => now()->subMinute()])->save();
    app(ExpireHolds::class)->run();
    // someone else takes the seat meanwhile
    app(ReserveInventory::class)->run($inv2->id, 1);

    postJson("/api/v1/admin/holds/{$h2->id}/payment-received", [], $hdr)
        ->assertStatus(202)->assertJsonPath('data.status', 'queued');
    expect(PaymentException::where('hold_id', $h2->id)
        ->where('type', 'payment_received_unfulfilled')->exists())->toBeTrue();
});

test('authorized adjustment is audited and cabin-capped without overbooking', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $flight = invFlight($company->id);
    FlightSeat::factory()->count(4)->create([
        'flight_id' => $flight->id, 'kind' => 'seat', 'cabin' => 'economy',
        'status' => 'available',
    ]);
    $inv = FlightInventory::factory()->create([
        'flight_id' => $flight->id, 'cabin' => 'economy',
        'authorized' => 2, 'sold' => 0, 'held' => 0,
    ]);
    actingAs(superAdmin(), 'sanctum');
    $hdr = ['X-Company-Id' => (string) $company->id];

    // +3 would exceed the 4 physical seats? 2+3=5 > 4 → rejected
    patchJson("/api/v1/admin/flight-inventory/{$inv->id}/adjust", [
        'delta' => 3, 'reason' => 'overshoot',
    ], $hdr)->assertUnprocessable();

    // overbooking flag allows it
    patchJson("/api/v1/admin/flight-inventory/{$inv->id}/adjust", [
        'delta' => 3, 'reason' => 'authorized oversell', 'overbooking' => true,
    ], $hdr)->assertOk()->assertJsonPath('data.authorized', 5);

    // audited
    getJson("/api/v1/admin/flight-inventory/{$inv->id}/adjustments", $hdr)
        ->assertOk()->assertJsonPath('data.0.delta', 3)
        ->assertJsonPath('data.0.reason', 'authorized oversell');
});

// ---- D2 audit: lifecycle races -------------------------------------------

test('parallel approve on one request: exactly one resolver wins', function (): void {
    $r = worker(['approval-setup']);
    $f = $this->contentionFixture = json_decode($r['out'], true);
    expect($f)->toHaveKeys(['request_id', 'approver_id', 'company_id']);

    $res = parallelWorkers(10, ['approve', (string) $f['request_id'], (string) $f['approver_id']]);

    expect(collect($res['codes'])->filter(fn ($c) => $c === 0)->count())->toBe(1)
        ->and(collect($res['codes'])->filter(fn ($c) => $c === 1)->count())->toBe(9);
    expect(ApprovalRequest::withoutGlobalScopes()->find($f['request_id'])
        ->status->value)->toBe('approved');
    // exactly one approval audit row — the event fired once
    expect(DB::table('audit_logs')->where('event', 'approval.approved')->count())->toBe(1);
})->group('concurrency');

test('parallel late-payment fulfil: sold counted exactly once', function (): void {
    $f = $this->contentionFixture = contentionFixture();
    $fh = worker(['fulfil-setup', 'b64:'.base64_encode(json_encode($f))]);
    $hold = json_decode($fh['out'], true);
    expect($hold)->toHaveKeys(['hold_id', 'inventory_id']);

    $r = parallelWorkers(2, ['fulfil', (string) $hold['hold_id']]);

    // both report fulfilled (the loser sees the winner's committed confirm)
    foreach ($r['out'] as $o) {
        expect(json_decode($o, true)['fulfilled'] ?? null)->toBeTrue();
    }
    $inv = FlightInventory::withoutGlobalScopes()->find($hold['inventory_id']);
    // qty=2 re-acquired + confirmed exactly once — not 4
    expect($inv->sold)->toBe(2)->and($inv->held)->toBe(0);
    expect(Hold::withoutGlobalScopes()->find($hold['hold_id'])->status->value)->toBe('confirmed');

    DB::beginTransaction();
})->group('concurrency');

test('parallel publish on one flight: one publishes, loser gets clean 422', function (): void {
    $f = $this->contentionFixture = contentionFixture();
    $fp = worker(['publish-setup', 'b64:'.base64_encode(json_encode($f))]);
    $pub = array_merge($f, json_decode($fp['out'], true));
    $this->contentionFixture = $pub;

    $r = parallelWorkers(2, ['publish', (string) $pub['flight_id']]);

    expect(collect($r['codes'])->filter(fn ($c) => $c === 0)->count())->toBe(1)
        ->and(collect($r['codes'])->filter(fn ($c) => $c === 1)->count())->toBe(1)
        // no crashes (unique violations / double seat copy)
        ->and(collect($r['codes'])->filter(fn ($c) => $c === 2)->count())->toBe(0);
    expect(DB::table('flight_seats')->where('flight_id', $pub['flight_id'])->count())->toBe(2);

    DB::beginTransaction();
})->group('concurrency');

test('parallel cabin-cap adjusts: capacity sum never exceeded', function (): void {
    $f = $this->contentionFixture = contentionFixture();
    DB::table('flight_seats')->insert(
        collect(range(1, 4))->map(fn ($i) => [
            'flight_id' => $f['flight_id'], 'kind' => 'seat', 'cabin' => 'economy',
            'status' => 'available', 'row_number' => $i, 'column_index' => 1,
            'seat_letter' => 'A', 'created_at' => now(), 'updated_at' => now(),
        ])->all(),
    );
    $inv = FlightInventory::factory()->create([
        'flight_id' => $f['flight_id'], 'cabin' => 'economy',
        'authorized' => 2, 'sold' => 0, 'held' => 0,
    ]);
    DB::commit();

    $r = parallelWorkers(2, ['adjust', (string) $inv->id, '2']);

    // 4 seats: +2 then +2 — only the first fits under the serialized cap
    expect(collect($r['codes'])->filter(fn ($c) => $c === 0)->count())->toBe(1)
        ->and(collect($r['codes'])->filter(fn ($c) => $c === 1)->count())->toBe(1);
    expect($inv->refresh()->authorized)->toBe(4);

    DB::beginTransaction();
})->group('concurrency');

test('availability read model exposes per-class availability', function (): void {
    seedIdentity();
    $company = skygoCompany();
    $flight = invFlight($company->id);
    FlightInventory::factory()->create([
        'flight_id' => $flight->id, 'cabin' => 'economy',
        'authorized' => 10, 'sold' => 2, 'held' => 3,
    ]);
    actingAs(superAdmin(), 'sanctum');

    getJson("/api/v1/admin/flights/{$flight->id}/availability",
        ['X-Company-Id' => (string) $company->id])
        ->assertOk()
        ->assertJsonPath('data.classes.0.available', 5);
});
