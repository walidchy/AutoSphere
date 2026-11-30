<?php

return [
    'mode' => env('CARD_PAYMENT_MODE', 'off'),
    'secret' => env('STRIPE_SECRET_KEY'),
    'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    'frontend_url' => env('FRONTEND_URL', 'http://127.0.0.1:5173'),
];
