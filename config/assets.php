<?php

return [
    'sepolia_rpc'=>env('RILLPAY_SEPOLIA_RPC'),
    'stripe_store'=>(int) env('RILLPAY_STRIPE_TEST_STORE_ID',0),
    'stripe_key'=>env('RILLPAY_STRIPE_TEST_KEY'),
];
