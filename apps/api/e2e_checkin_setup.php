<?php

declare(strict_types=1);
use App\Models\FareFamily;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\FlightSeat;

// e2e fixture: a published flight on flight-131's route departing inside
// the 24h check-in window (SK88{tag}1, now+12h) with three flight seats —
// idempotent: an existing fixture flight is reset rather than duplicated.
// Echoes ids as JSON. Throwaway.

$src = Flight::query()->withoutGlobalScopes()->findOrFail(131);
$family = FareFamily::query()->withoutGlobalScopes()
    ->where('company_id', $src->company_id)->whereNotNull('booking_class_id')
    ->whereHas('fares', fn ($q) => $q->where('route_id', $src->route_id))
    ->firstOrFail();

$tag = (string) getenv('E2E_TAG'); // worker tag keeps parallel projects apart
$dep = now('UTC')->addHours(12);
$f = Flight::query()->withoutGlobalScopes()
    ->where('company_id', $src->company_id)->where('flight_number', "SK88{$tag}1")
    ->where('flight_date', $dep->toDateString())->first();
if ($f === null) {
    $f = new Flight;
    $f->company_id = $src->company_id;
    $f->route_id = $src->route_id;
    $f->flight_number = "SK88{$tag}1";
    $f->flight_date = $dep->toDateString();
    $f->aircraft_type_id = $src->aircraft_type_id;
    $f->published_at = now('UTC');
    $f->is_manual = true;
}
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

foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $i => $letter) {
    FlightSeat::query()->updateOrCreate(
        ['flight_id' => $f->id, 'row_number' => 9, 'seat_letter' => $letter],
        ['cabin' => 'economy', 'kind' => 'seat', 'status' => 'available', 'column_index' => $i],
    );
}

echo json_encode([
    'flight_id' => $f->id,
    'family_id' => $family->id,
    'flight_number' => "SK88{$tag}1",
]);
