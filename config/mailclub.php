<?php

return [
    // Tipo de suscripción de Cashier que identifica al Mail Club en la tabla `subscriptions`.
    'subscription_type' => 'mail-club',

    // Price recurrente mensual creado en Stripe (price_...). El precio efectivo lo define Stripe,
    // nunca el texto "precio mostrado" que se edita en el panel.
    'stripe_price_id' => env('MAIL_CLUB_STRIPE_PRICE_ID'),
];
