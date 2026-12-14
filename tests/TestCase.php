<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use App\Support\FormTrap;
use Illuminate\Support\Facades\Http;
use Stripe\ApiRequestor;
use Tests\Support\BlockedStripeHttpClient;

abstract class TestCase extends BaseTestCase
{
    /** Token válido de la trampa anti-bot, como si el formulario se hubiera mostrado hace 10 segundos. */
    protected function formToken(?int $secondsAgo = 10): string
    {
        return FormTrap::issue(now()->subSeconds($secondsAgo));
    }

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
            // Los valores SEO_* del .env local no deben influir en los tests.
            'seo.profile_name' => 'Rexalmajestad',
            'seo.job_title' => null,
            'seo.description' => null,
            'seo.email' => null,
            'seo.telephone' => null,
            'seo.city' => null,
            'seo.region' => null,
            'seo.country' => null,
            'seo.site_url' => null,
            'seo.image' => null,
        ]);

        // Vaciar claves no basta (StripeClient puede recibir otra por parámetro): se bloquea también el transporte.
        ApiRequestor::setHttpClient(new BlockedStripeHttpClient);
        Http::preventStrayRequests();
    }
}
