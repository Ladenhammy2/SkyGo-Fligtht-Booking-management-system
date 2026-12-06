<?php

/**
 * E2E inventory top-up — dev fixtures accumulate sold/held seats on the
 * flights the Playwright specs book (flight 131 etc.). `available` is a
 * generated column (authorized - sold - held), so bumping `authorized`
 * guarantees headroom regardless of accumulated fixture bookings.
 * Run via: php artisan tinker --execute="include 'e2e_inventory_setup.php';"
 */

use Illuminate\Support\Facades\DB;

$flightIds = DB::table('flights')
    ->where('dep_at_utc', '>', now())
    ->pluck('id');

$touched = DB::table('flight_inventory')
    ->whereIn('flight_id', $flightIds)
    ->where('authorized', '>', 0)
    ->update(['authorized' => DB::raw('sold + held + 100')]);

echo json_encode(['ok' => true, 'rows' => $touched]).PHP_EOL;
