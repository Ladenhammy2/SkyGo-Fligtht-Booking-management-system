<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Feature flags — ops kill-switches for go-live. Env-driven so a deploy
    | can flip behaviour without a code change; each flag defaults to the
    | safe on-state. `Feature::enabled('name')` is the only read path.
    |--------------------------------------------------------------------------
    */

    // Maintenance write-freeze: all mutating API verbs 503 except auth +
    // provider webhooks (they're retry-critical). Flip during the data
    // step of a zero-downtime deploy; flip back after verify.
    'read_only' => (bool) env('FEATURE_READ_ONLY', false),

    // Public CMS surface (banners/offers/faqs/pages).
    'cms' => (bool) env('FEATURE_CMS', true),

    // Self-service check-in + boarding-pass issuance.
    'checkin' => (bool) env('FEATURE_CHECKIN', true),

    // Self-service disruption actions (rebook / refund) on manage.
    'disruption_selfservice' => (bool) env('FEATURE_DISRUPTION_SELFSERVICE', true),

];
