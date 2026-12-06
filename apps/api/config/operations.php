<?php

declare(strict_types=1);

return [
    // delay (minutes) that opens a disruption case for a flight
    'delay_threshold_minutes' => env('OPS_DELAY_THRESHOLD_MIN', 120),
    // ±days a disrupted passenger may rebook into
    'rebook_window_days' => env('OPS_REBOOK_WINDOW_DAYS', 3),
    // alerts — thresholds for the ops:check-alerts sweep
    'alert' => [
        // payment failure spike: fail rate within the window + min fails
        'payfail_window_min' => env('OPS_PAYFAIL_WINDOW_MIN', 60),
        'payfail_rate' => env('OPS_PAYFAIL_RATE', 0.30),
        'payfail_min_failed' => env('OPS_PAYFAIL_MIN_FAILED', 5),
        // queued jobs backlog
        'queue_backlog' => env('OPS_QUEUE_BACKLOG', 100),
        // expired-but-unreleased holds
        'hold_expiry_backlog' => env('OPS_HOLD_EXPIRY_BACKLOG', 20),
        // published flights with no aircraft within N days of departure
        'no_aircraft_days' => env('OPS_NO_AIRCRAFT_DAYS', 7),
    ],
];
