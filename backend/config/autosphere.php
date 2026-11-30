<?php

return [
    'currency' => env('BUSINESS_CURRENCY', 'MAD'),
    'timezone' => env('BUSINESS_TIMEZONE', 'Africa/Casablanca'),
    'name' => env('BUSINESS_NAME', 'AutoSphere'),
    'hold_minutes' => 30,
    'included_km_per_day' => 250,
    'extra_km_price' => 200,
    'late_hour_price' => 5000,
    'payment_at_pickup' => true,
    'rent_terms' => 'Bring your identification and confirm the branch requirements before pickup. Pending requests expire after 30 minutes unless confirmed.',
    'demo' => env('AUTOSPHERE_DEMO', false),
    'email_delivery' => env('AUTOSPHERE_EMAIL_ENABLED', false),
    'require_verified_email' => env('AUTOSPHERE_REQUIRE_VERIFIED_EMAIL', false),
];
