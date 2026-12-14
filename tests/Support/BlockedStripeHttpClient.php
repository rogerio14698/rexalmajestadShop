<?php

namespace Tests\Support;

use LogicException;
use Stripe\HttpClient\ClientInterface;

/** Cliente HTTP de Stripe para tests: cualquier intento de salir a la red falla de forma explícita. */
class BlockedStripeHttpClient implements ClientInterface
{
    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        throw new LogicException("Llamada real a Stripe bloqueada en tests: {$method} {$absUrl}");
    }
}
