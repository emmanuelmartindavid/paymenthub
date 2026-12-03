<?php

return [
    'api_token' => env('PAYMENTHUB_API_TOKEN'),
    'merchant' => env('PAYMENTHUB_MERCHANT', 'demo'),
    'webhook_secrets' => [
        'atlas' => env('PAYMENTHUB_ATLAS_WEBHOOK_SECRET'),
        'nova' => env('PAYMENTHUB_NOVA_WEBHOOK_SECRET'),
    ],
    'webhook_tolerance_seconds' => 300,
];
