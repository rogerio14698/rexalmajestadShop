<?php

return [
    'currency' => strtoupper(env('COMMERCE_CURRENCY', 'EUR')),
    'prices_include_tax' => (bool) env('PRICES_INCLUDE_TAX', true),
    // Stripe exige que la sesión Checkout dure al menos 30 min; la reserva debe cubrirla.
    'stock_reservation_minutes' => max(35, (int) env('STOCK_RESERVATION_MINUTES', 35)),
    'business' => [
        'legal_name' => env('BUSINESS_LEGAL_NAME'),
        'tax_id' => env('BUSINESS_TAX_ID'),
        'address' => env('BUSINESS_ADDRESS'),
        'city' => env('BUSINESS_CITY'),
        'postal_code' => env('BUSINESS_POSTAL_CODE'),
        'country_code' => env('BUSINESS_COUNTRY_CODE'),
        'email' => env('BUSINESS_EMAIL'),
    ],
];
