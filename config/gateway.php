<?php

return [
    'endpoints' => ['nile' => 'https://nile.trongrid.io', 'mainnet' => 'https://api.trongrid.io'],
    'contracts' => [
        'nile' => env('NILE_TEST_TOKEN'),
        'mainnet' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t',
    ],
    'alert_email' => env('RILLPAY_ALERT_EMAIL'),
    'trongrid_key' => env('TRONGRID_API_KEY'),
    'pilot_store' => (int) env('RILLPAY_PILOT_STORE_ID', 0),
    'pilot_limit' => env('RILLPAY_PILOT_MAX_USDT', '10'),
    'pilot_enabled' => (bool) env('RILLPAY_PILOT_ENABLED', false),
];
