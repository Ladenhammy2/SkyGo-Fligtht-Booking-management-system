<?php

use App\Domain\Inventory\Actions\ExpireHolds;
use App\Domain\Inventory\Actions\ReserveInventory;
use App\Domain\Inventory\Actions\ReserveSeat;
use App\Domain\Inventory\Services\InventoryService;
use App\Models\AircraftType;
use App\Models\Airport;
use App\Models\Company;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\FlightSeat;
use App\Models\Hold;
use App\Models\Route;
use Illuminate\Contracts\Console\Kernel;

/**
 * Parallel-contention worker for the Phase 5 hard gate.
 *
 * Spawned via proc_open from InventoryTest so InnoDB row locks — not
 * the test transaction — decide who wins. Runs autocommit: fixture rows
 * created here are visible to every sibling worker immediately.
 *
 *   php tests/Support/inv_worker.php setup
 *   php tests/Support/inv_worker.php cleanup          <payload-json>
 *   php tests/Support/inv_worker.php reserve-inv      <inventory_id> <qty>
 *   php tests/Support/inv_worker.php reserve-seat     <seat_id>
 *   php tests/Support/inv_worker.php expire           <batch>
 *   php tests/Support/inv_worker.php seed-holds       <payload-json>
 *
 * Fixture commands print JSON on stdout; contention commands exit
 * 0 (winner) or 1 (lost / sold out).
 */
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$cmd = $argv[1] ?? '';

// cmd.exe-safe payload channel: args as "b64:<base64-json>"
$decode = static fn (string $arg): array => str_starts_with($arg, 'b64:')
    ? (json_decode(base64_decode(substr($arg, 4)), true) ?? [])
    : (json_decode($arg, true) ?? []);

switch ($cmd) {
    case 'setup':
        $company = Company::factory()->create();
        $type = AircraftType::factory()->create();
        $airports = Airport::factory()->count(2)->create();
        $route = Route::factory()->create([
            'company_id' => $company->id,
            'origin_airport_id' => $airports[0]->id,
            'destination_airport_id' => $airports[1]->id,
        ]);
        $flight = Flight::factory()->published()->create([
            'company_id' => $company->id,
            'route_id' => $route->id,
            'aircraft_type_id' => $type->id,
            'flight_date' => '2026-11-01',
            'dep_at_utc' => '2026-11-01 08:00:00',
            'arr_at_utc' => '2026-11-01 10:00:00',
            'status' => 'scheduled',
        ]);
        echo json_encode([
            'company_id' => $company->id,
            'aircraft_type_id' => $type->id,
            'airport_ids' => $airports->pluck('id')->all(),
            'country_ids' => $airports->map(fn ($a) => $a->city?->country_id)->all(),
            'city_ids' => $airports->pluck('city_id')->all(),
            'route_id' => $route->id,
            'flight_id' => $flight->id,
        ]);
        exit(0);

    case 'cleanup':
        $f = $decode($argv[2] ?? '{}');
        $flightIds = FlightInventory::where('flight_id', $f['flight_id'] ?? 0)
            ->pluck('flight_id');
        $holdIds = Hold::where('flight_id', $f['flight_id'] ?? 0)->pluck('id');
        DB::table('hold_seats')->whereIn('hold_id', $holdIds)->delete();
        DB::table('hold_items')->whereIn('hold_id', $holdIds)->delete();
        DB::table('payment_exceptions')->whereIn('hold_id', $holdIds)->delete();
        Hold::whereIn('id', $holdIds)->delete();
        DB::table('inventory_adjustments')->whereIn('flight_inventory_id',
            FlightInventory::where('flight_id', $f['flight_id'] ?? 0)->pluck('id'))->delete();
        FlightInventory::where('flight_id', $f['flight_id'] ?? 0)->delete();
        FlightSeat::where('flight_id', $f['flight_id'] ?? 0)->delete();
        Flight::withoutGlobalScopes()->where('id', $f['flight_id'] ?? 0)->delete();
        Route::withoutGlobalScopes()->where('id', $f['route_id'] ?? 0)->delete();
        Airport::withoutGlobalScopes()->whereIn('id', $f['airport_ids'] ?? [])->delete();
        AircraftType::where('id', $f['aircraft_type_id'] ?? 0)->delete();
        Company::withoutGlobalScopes()->where('id', $f['company_id'] ?? 0)->delete();
        DB::table('cities')->whereIn('id', $f['city_ids'] ?? [])->delete();
        DB::table('countries')->whereIn('id', $f['country_ids'] ?? [])->delete();
        exit(0);

    case 'reserve-inv':
        $ok = app(ReserveInventory::class)
            ->run((int) $argv[2], (int) $argv[3]);
        exit($ok ? 0 : 1);

    case 'reserve-seat':
        $ok = app(ReserveSeat::class)
            ->run((int) $argv[2]);
        exit($ok ? 0 : 1);

    case 'seed-holds':
        // create N expired holds of qty Q against inventory I — committed for the workers
        $f = $decode($argv[2]);
        $svc = app(InventoryService::class);
        $flight = Flight::withoutGlobalScopes()->find($f['flight_id']);
        $ids = [];
        for ($i = 0; $i < $f['n']; $i++) {
            $h = $svc->createHold($flight,
                [['flight_inventory_id' => $f['inventory_id'], 'qty' => $f['qty']]],
                [], null, 'EXP-'.getmypid().'-'.$i);
            $h->forceFill(['expires_at' => now()->subMinute()])->save();
            $ids[] = $h->id;
        }
        echo json_encode(['hold_ids' => $ids]);
        exit(0);

    case 'expire':
        $r = app(ExpireHolds::class)
            ->run((int) ($argv[2] ?? 50), 'worker-'.getmypid());
        echo json_encode($r);
        exit(0);

    default:
        fwrite(STDERR, "unknown command: {$cmd}\n");
        exit(2);
}
