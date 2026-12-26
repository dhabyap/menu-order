<?php

return [
    'name' => env('PLATFORM_NAME', 'WarungLink'),
    'domain' => env('PLATFORM_DOMAIN'),
    'trial_days' => (int) env('PLATFORM_TRIAL_DAYS', 14),
    'billing_webhook_secret' => env('BILLING_WEBHOOK_SECRET', 'warunglink-dev-webhook-secret'),
];
