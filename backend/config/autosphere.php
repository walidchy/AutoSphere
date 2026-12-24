<?php

return [
    // Public catalog requests that one address may make each minute.
    'catalog_per_minute' => (int) env('AUTOSPHERE_CATALOG_PER_MINUTE', 100),
    'currency' => env('BUSINESS_CURRENCY', 'MAD'),
    'timezone' => env('BUSINESS_TIMEZONE', 'Africa/Casablanca'),
    'name' => env('BUSINESS_NAME', 'AutoSphere'),
    'hold_minutes' => 30,
    'included_km_per_day' => 250,
    'extra_km_price' => 200,
    'late_hour_price' => 5000,
    'payment_at_pickup' => true,
    'maintenance_notice_days' => (int) env('AUTOSPHERE_MAINTENANCE_NOTICE_DAYS', 14),
    'maintenance_notice_km' => (int) env('AUTOSPHERE_MAINTENANCE_NOTICE_KM', 500),
    'rent_terms' => 'Bring your identification and confirm the branch requirements before pickup. Pending requests expire after 30 minutes unless confirmed.',
    'demo' => env('AUTOSPHERE_DEMO', false),
    'email_delivery' => env('AUTOSPHERE_EMAIL_ENABLED', false),
    'require_verified_email' => env('AUTOSPHERE_REQUIRE_VERIFIED_EMAIL', false),
];
