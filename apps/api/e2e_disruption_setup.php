<?php

declare(strict_types=1);
use App\Models\FareFamily;
use App\Models\Flight;
use App\Models\FlightInventory;

// e2e fixture: two same-route published flights (SK99{tag}8/SK99{tag}9,
// +60d) with inventory on the route-priced family — idempotent: an
// existing pair is reset to scheduled rather than duplicated. Echoes ids
// as JSON. Throwaway.

$src = Flight::query()->withoutGlobalScopes()->findOrFail(131);
$family = FareFamily::query()->withoutGlobalScopes()
    ->where('company_id', $src->company_id)->whereNotNull('booking_class_id')
    ->whereHas('fares', fn ($q) => $q->where('route_id', $src->route_id))
    ->firstOrFail();

$tag = (string) getenv('E2E_TAG'); // worker tag keeps parallel projects apart
$ids = [];
foreach ([["SK99{$tag}8", 60], ["SK99{$tag}9", 61]] as [$no, $days]) {
    $dep = now('UTC')->addDays($days)->setTime(9, 0);
    $f = Flight::query()->withoutGlobalScopes()
        ->where('company_id', $src->company_id)->where('flight_number', $no)
        ->where('flight_date', $dep->toDateString())->first();
    if ($f === null) {
        $f = new Flight;
        $f->company_id = $src->company_id;
        $f->route_id = $src->route_id;
        $f->flight_number = $no;
        $f->flight_date = $dep->toDateString();
        $f->aircraft_type_id = $src->aircraft_type_id;
        $f->published_at = now('UTC');
        $f->is_manual = true;
    }
    // reset — a prior run may have cancelled/disrupted this flight
    $f->dep_at_utc = $dep;
    $f->arr_at_utc = $dep->copy()->addHours(3);
    $f->status = 'scheduled';
    $f->est_dep_at_utc = null;
    $f->est_arr_at_utc = null;
    $f->save();
    FlightInventory::query()->updateOrCreate(
        ['flight_id' => $f->id, 'booking_class_id' => $family->booking_class_id],
        ['cabin' => 'economy', 'authorized' => 40, 'sold' => 0, 'held' => 0],
    );
    $ids[] = $f->id;
}

echo json_encode(['flight_id' => $ids[0], 'alt_id' => $ids[1], 'family_id' => $family->id,
    'flight_number' => "SK99{$tag}8", 'alt_number' => "SK99{$tag}9"]);
