<?php

/**
 * SkyGo domain settings. Values are mirrored into the admin "System
 * Settings" table in Phase 14; env provides deployment defaults.
 * Display-layer rendering must go through MoneyText / DateTimeText —
 * these defaults drive both.
 */
return [
    'brand' => 'SkyGo',

    'defaults' => [
        'currency' => env('SKYGO_DEFAULT_CURRENCY', 'USD'),
        'currency_precision' => (int) env('SKYGO_CURRENCY_PRECISION', 2),
        'timezone' => env('SKYGO_TIMEZONE', 'Africa/Juba'),
        'date_format' => env('SKYGO_DATE_FORMAT', 'd M Y'),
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
];
