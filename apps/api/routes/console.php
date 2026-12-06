<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;

// §6 claim-then-process hold expiry — every minute, no overlap.
Schedule::command('inventory:expire-holds --batch=200')
    ->everyMinute()
    ->withoutOverlapping();

// Booking-level sweep: lapsed hold → booking expired + seats released.
Schedule::command('bookings:expire-due --batch=200')
    ->everyMinute()
    ->withoutOverlapping();

// Daily settlement reconciliation — payments vs ledger cash postings.
Schedule::command('payments:reconcile')
    ->dailyAt('00:30')
    ->withoutOverlapping();

// Ops alert sweep — payment spike, queue backlog, hold expiry, no-aircraft.
Schedule::command('ops:check-alerts')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Dashboard metric snapshots — aggregate tables keep /admin/dashboard <500ms.
Schedule::command('metrics:refresh')
    ->everyFiveMinutes()
    ->withoutOverlapping();
