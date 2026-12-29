<?php

return [
    // Phase 4: enable locally only after the full test suite passes and Sandbox credentials are ready.
    'enabled' => (bool) env('KASKITA_QRIS_ENABLED', false),
    // Independent opt-in: manual QRIS checks still work when webhook is disabled.
    'webhook_enabled' => (bool) env('KASKITA_QRIS_WEBHOOK_ENABLED', false),
    'provider' => 'midtrans',
    'environment' => 'sandbox',
    // Intentionally not configurable: this version must never call the production endpoint.
    'base_url' => 'https://api.sandbox.midtrans.com',
    'merchant_id' => env('MIDTRANS_SANDBOX_MERCHANT_ID'),
    'server_key' => env('MIDTRANS_SANDBOX_SERVER_KEY'),
    // Recent Midtrans accounts use a separate key for notification signatures.
    'signature_secret_key' => env('MIDTRANS_SANDBOX_SIGNATURE_SECRET_KEY'),
];
