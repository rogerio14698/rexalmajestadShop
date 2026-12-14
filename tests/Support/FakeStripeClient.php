<?php

namespace Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use Stripe\Checkout\Session;
use Stripe\Customer;
use Stripe\Price;
use Stripe\StripeClient;

/** Doble de StripeClient para tests: registra lo que se le pide y no sale nunca a la red. */
class FakeStripeClient
{
    /** @var list<array<string, mixed>> */
    public array $sessionsCreated = [];

    /** @var list<string> Estados de las suscripciones que "Stripe" dice tener para el cliente. */
    public array $liveStatuses = [];

    public int $subscriptionListings = 0;

    public object $prices;

    public object $customers;

    public object $subscriptions;

    public object $checkout;

    public function __construct()
    {
        $root = $this;
        $this->prices = new class
        {
            public function retrieve(string $id)
            {
                return Price::constructFrom([
                    'id' => $id, 'object' => 'price', 'active' => true, 'type' => 'recurring', 'currency' => 'eur',
                    'unit_amount' => 1000, 'billing_scheme' => 'per_unit',
                    'recurring' => ['interval' => 'month', 'interval_count' => 1, 'usage_type' => 'licensed'],
                ]);
            }
        };
        $this->customers = new class
        {
            public function create(array $params = [])
            {
                return Customer::constructFrom(['id' => 'cus_fake', 'object' => 'customer']);
            }

            public function retrieve(string $id, array $params = [])
            {
                return Customer::constructFrom(['id' => $id, 'object' => 'customer']);
            }

            public function update(string $id, array $params = [])
            {
                return Customer::constructFrom(['id' => $id, 'object' => 'customer']);
            }
        };
        $this->subscriptions = new class($root)
        {
            public function __construct(private FakeStripeClient $root) {}

            public function all(array $params = [])
            {
                $this->root->subscriptionListings++;

                return (object) ['data' => array_map(fn (string $status) => (object) ['status' => $status], $this->root->liveStatuses)];
            }
        };
        $this->checkout = new class($root)
        {
            public object $sessions;

            public function __construct(FakeStripeClient $root)
            {
                $this->sessions = new class($root)
                {
                    public function __construct(private FakeStripeClient $root) {}

                    public function create(array $params = [], $options = null)
                    {
                        $this->root->sessionsCreated[] = $params;
                        $id = 'cs_test_fake_'.count($this->root->sessionsCreated);

                        return Session::constructFrom(['id' => $id, 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/'.$id]);
                    }
                };
            }
        };
    }

    public function install(Application $app): self
    {
        $app->bind(StripeClient::class, fn () => $this);

        return $this;
    }
}
