<?php

/**
 * SkyGo domain settings. Values are mirrored into the admin "System
 * Settings" table in Phase 14; env provides deployment defaults.
 * Display-layer rendering must go through MoneyText / DateTimeText —
 * these defaults drive both.
 */
return [
    'brand' => 'SkyGo',

    // Company that owns customer-facing activity when a request carries no
    // company context (guests + customers). Seeded in Phase 1.
    'default_company_code' => env('SKYGO_DEFAULT_COMPANY', 'SKYGO'),

    // Public multi-tenant map: hostname → company code. Guests hitting a
    // mapped host resolve that company instead of default_company_code, so a
    // second company's flights/content surface on its own domain.
    // Example: 'public_companies' => ['flights.acme.example' => 'ACME'],
    'public_companies' => [],

    'urls' => [
        'admin' => env('SKYGO_ADMIN_URL', 'http://localhost:5173'),
        'web' => env('SKYGO_WEB_URL', 'http://localhost:3000'),
    ],

    'defaults' => [
        'currency' => env('SKYGO_DEFAULT_CURRENCY', 'USD'),
        'currency_precision' => (int) env('SKYGO_CURRENCY_PRECISION', 2),
        'timezone' => env('SKYGO_TIMEZONE', 'Africa/Juba'),
        'date_format' => env('SKYGO_DATE_FORMAT', 'd M Y'),
    ],

    'auth' => [
        // Progressive lockout: N failed password attempts → timed lock.
        'max_attempts' => (int) env('SKYGO_AUTH_MAX_ATTEMPTS', 5),
        'lock_minutes' => (int) env('SKYGO_AUTH_LOCK_MINUTES', 15),
        // Initial super-admin password for DatabaseSeeder (rotated on first login).
        'seed_admin_password' => env('SKYGO_SEED_ADMIN_PASSWORD', 'ChangeMe!2026'),
    ],

    'booking' => [
        'hold_ttl_minutes' => (int) env('SKYGO_HOLD_TTL_MINUTES', 15),
        'max_passengers' => (int) env('SKYGO_MAX_PASSENGERS', 9),
        'pnr_alphabet' => 'ABCDEFGHJKMNPQRSTUVWXYZ23456789', // unambiguous
        'pnr_length' => 6,
    ],

    'checkin' => [
        'opens_hours' => (int) env('SKYGO_CHECKIN_OPENS_HOURS', 24),
        'closes_minutes' => (int) env('SKYGO_CHECKIN_CLOSES_MINUTES', 60),
    ],

    'holds' => [
        // claim-then-process batch size + stale-claim timeout (MariaDB §6)
        'expiry_batch' => 200,
        'claim_timeout_seconds' => 120,
    ],

    'throttle' => [
        // Shared guest bucket for the booking/manage/checkin route groups
        // ("maxAttempts,decayMinutes"). Dev + e2e need headroom for polling.
        'public' => env('SKYGO_THROTTLE_PUBLIC', '60,1'),
    ],
];
