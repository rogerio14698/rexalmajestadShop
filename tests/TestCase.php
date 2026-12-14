<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Stripe\ApiRequestor;
use Tests\Support\BlockedStripeHttpClient;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Ningún test debe poder llamar a Stripe ni PayPal reales aunque el .env local tenga credenciales de prueba.
        config([
            'cashier.key' => null,
            'cashier.secret' => null,
            'cashier.webhook.secret' => null,
            'services.paypal.client_id' => null,
            'services.paypal.secret' => null,
            'services.paypal.webhook_id' => null,
            'mailclub.stripe_price_id' => null,
        ]);

        // Vaciar claves no basta (StripeClient puede recibir otra por parámetro): se bloquea también el transporte.
        ApiRequestor::setHttpClient(new BlockedStripeHttpClient);
        Http::preventStrayRequests();
    }
}
