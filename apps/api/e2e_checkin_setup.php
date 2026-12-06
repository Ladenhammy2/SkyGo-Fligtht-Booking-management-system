<?php

declare(strict_types=1);

// e2e fixture: a published flight on flight-131's route departing inside
// the 24h check-in window (SK88{tag}1, now+12h) with three flight seats —
// idempotent: an existing fixture flight is reset rather than duplicated.
// Echoes ids as JSON. Throwaway.

$src = App\Models\Flight::query()->withoutGlobalScopes()->findOrFail(131);
$family = App\Models\FareFamily::query()->withoutGlobalScopes()
    ->where('company_id', $src->company_id)->whereNotNull('booking_class_id')
    ->whereHas('fares', fn ($q) => $q->where('route_id', $src->route_id))
    ->firstOrFail();

$tag = (string) getenv('E2E_TAG'); // worker tag keeps parallel projects apart
$dep = now('UTC')->addHours(12);
$f = App\Models\Flight::query()->withoutGlobalScopes()
    ->where('company_id', $src->company_id)->where('flight_number', "SK88{$tag}1")
    ->where('flight_date', $dep->toDateString())->first();
if ($f === null) {
    $f = new App\Models\Flight;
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

App\Models\FlightInventory::query()->updateOrCreate(
    ['flight_id' => $f->id, 'booking_class_id' => $family->booking_class_id],
    ['cabin' => 'economy', 'authorized' => 40, 'sold' => 0, 'held' => 0],
);

foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $i => $letter) {
    App\Models\FlightSeat::query()->updateOrCreate(
        ['flight_id' => $f->id, 'row_number' => 9, 'seat_letter' => $letter],
        ['cabin' => 'economy', 'kind' => 'seat', 'status' => 'available', 'column_index' => $i],
    );
}

echo json_encode([
    'flight_id' => $f->id,
    'family_id' => $family->id,
    'flight_number' => "SK88{$tag}1",
]);
