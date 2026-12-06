<?php

declare(strict_types=1);

return [
    // delay (minutes) that opens a disruption case for a flight
    'delay_threshold_minutes' => env('OPS_DELAY_THRESHOLD_MIN', 120),
    // ±days a disrupted passenger may rebook into
    'rebook_window_days' => env('OPS_REBOOK_WINDOW_DAYS', 3),
    // hours a notified passenger has to respond before the row expires
    'disruption_respond_hours' => env('OPS_DISRUPTION_RESPOND_HOURS', 72),
    // data retention — how long transient/operational tables keep rows
    'retention' => [
        'price_quotes_days' => env('RETENTION_PRICE_QUOTES_DAYS', 7),
        'booking_otps_days' => env('RETENTION_BOOKING_OTPS_DAYS', 1),
        'notifications_days' => env('RETENTION_NOTIFICATIONS_DAYS', 90),
        'audit_logs_days' => env('RETENTION_AUDIT_LOGS_DAYS', 730),
        'boarding_scans_days' => env('RETENTION_BOARDING_SCANS_DAYS', 365),
    ],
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
        // oldest unreserved job age (seconds) — a stalled worker, not depth
        'queue_lag_seconds' => env('OPS_QUEUE_LAG_SECONDS', 300),
        // unprocessed provider webhooks older than N minutes
        'webhook_lag_minutes' => env('OPS_WEBHOOK_LAG_MIN', 5),
        // failed_jobs landed within the last hour (error-rate proxy
        // until APM ships real p95/error-rate metrics)
        'job_failures_per_hour' => env('OPS_JOB_FAILURES_PER_HOUR', 5),
        // free bytes on the app disk
        'disk_free_bytes' => env('OPS_DISK_FREE_BYTES', 2 * 1024 * 1024 * 1024),
    ],
];
