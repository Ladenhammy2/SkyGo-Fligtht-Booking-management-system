<?php

use App\Models\Flight;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

// Per-flight seat-availability feed — staff of the flight's company only.
Broadcast::channel('flight.{flightId}', function ($user, $flightId) {
    $flight = Flight::query()->withoutGlobalScopes()
        ->find((int) $flightId);
    if ($flight === null) {
        return false;
    }
    if ($user->hasRole('super-admin')) {
        return true;
    }

    return (int) $user->company_id === (int) $flight->company_id;
});
