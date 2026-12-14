<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;

// Queue drain — the scheduler doubles as the worker so no separate
// queue:work daemon is needed (same pattern as the pay project).
Schedule::command('queue:work --stop-when-empty --sleep=1 --tries=2')
    ->everyMinute()
    ->withoutOverlapping();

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

// 330-day flight horizon gap-fill — keeps the sellable network topped up.
Schedule::command('flights:generate')
    ->dailyAt('02:00')
    ->withoutOverlapping();

// Expire notified-but-unanswered disruption rows so cases can auto-close.
Schedule::command('disruptions:expire-stale')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Data retention — transient + operational tables (quotes, OTPs, notification
// outbox, audit log, boarding scans) pruned per operations.retention config.
Schedule::command('model:prune')
    ->dailyAt('03:30')
    ->withoutOverlapping();

// Sanctum token hygiene — drop tokens expired >30 days.
Schedule::command('sanctum:prune-expired --hours=720')
    ->daily();
