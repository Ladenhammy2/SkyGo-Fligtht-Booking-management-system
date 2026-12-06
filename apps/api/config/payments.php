<?php

declare(strict_types=1);

return [

    /*
     * Enabled provider keys (PaymentRegistry). 'fake' is a deterministic
     * dev/test rail — disable in real production.
     */
    'enabled' => array_filter(explode(',', (string) env('PAYMENTS_ENABLED', 'offline,fake,momo,hosted_card'))),

    /*
     * Offline (cash/bank receipt) captures above this minor-unit amount are
     * staged through maker-checker (ApprovalService) instead of settling
     * immediately.
     */
    'offline_threshold_minor' => (int) env('PAYMENTS_OFFLINE_THRESHOLD_MINOR', 5_000_000),

    /*
     * Staff-initiated refunds at or above this minor-unit amount stage through
     * maker-checker (ApprovalService). Customer-initiated refunds ($actor null)
     * always execute — the fare rules are the check.
     */
    'refund_threshold_minor' => (int) env('PAYMENTS_REFUND_THRESHOLD_MINOR', 1_000_000),

    /*
     * Webhook shared secrets per provider. The 'fake' provider defaults to
     * a public dev secret; real providers MUST be env-configured.
     */
    'webhook_secrets' => [
        'fake' => env('PAYMENTS_FAKE_SECRET', 'fake-webhook-secret'),
        'momo' => env('PAYMENTS_MOMO_SECRET', ''),
        'hosted_card' => env('PAYMENTS_HOSTED_CARD_SECRET', ''),
    ],

    /*
     * Fraud rules — matches hold the payment `pending` and open a
     * fraud_reviews row instead of settling.
     */
    'fraud' => [
        'amount_mismatch' => true,
        'max_failed_attempts' => 3,      // per booking, rolling
    ],
];
