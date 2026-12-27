<?php

return [

    'stripe' => [
        'public_key' => env('STRIPE_PUBLIC_KEY', ''),
        'secret_key' => env('STRIPE_SECRET_KEY', ''),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET', ''),
        'mode' => env('STRIPE_MODE', 'test'),
    ],

    'paypal' => [
        'public_key' => env('PAYPAL_CLIENT_ID', ''),
        'secret_key' => env('PAYPAL_CLIENT_SECRET', ''),
        'webhook_secret' => env('PAYPAL_WEBHOOK_ID', ''),
        'mode' => env('PAYPAL_MODE', 'test'),
    ],

    // Manual PromptPay transfer shown on the plan checkout page. Hidden unless an id is set
    // and the plan is priced in THB. Payments made this way are confirmed by hand by an admin.
    'promptpay' => [
        'id' => env('PROMPTPAY_ID'),
        'name' => env('PROMPTPAY_NAME', ''),
        'note' => env('PROMPTPAY_NOTE', ''),
    ],

];
