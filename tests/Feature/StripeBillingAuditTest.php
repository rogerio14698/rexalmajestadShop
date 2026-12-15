<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\CommerceConfigurationException;
use App\Models\Address;
use App\Models\MailClubPayment;
use App\Models\MailClubSetting;
use App\Models\Order;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\MailClub\SubscriptionGateway;
use App\Services\MailClub\SubscriptionSync;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Cashier\Cashier;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\Checkout\Session;
use Stripe\Customer;
use Stripe\Exception\InvalidRequestException;
use Stripe\Price;
use Stripe\StripeClient;
use Tests\TestCase;

class StripeBillingAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_any_attempt_to_reach_stripe_during_tests_is_blocked(): void
    {
        config(['cashier.secret' => 'sk_test_not_real']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('bloqueada en tests');
        Cashier::stripe()->prices->retrieve('price_anything');
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidPrices(): array
    {
        return [
            'inactivo' => [['active' => false], 'inactivo'],
            'no recurrente' => [['type' => 'one_time', 'recurring' => null], 'no es recurrente'],
            'anual' => [['recurring' => ['interval' => 'year', 'interval_count' => 1, 'usage_type' => 'licensed']], 'mensual'],
            'cada dos meses' => [['recurring' => ['interval' => 'month', 'interval_count' => 2, 'usage_type' => 'licensed']], 'mensual'],
            'medido' => [['recurring' => ['interval' => 'month', 'interval_count' => 1, 'usage_type' => 'metered']], 'uso medido'],
            'moneda' => [['currency' => 'usd'], 'moneda'],
            'sin importe fijo' => [['unit_amount' => null, 'billing_scheme' => 'tiered'], 'importe fijo'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidPrices')]
    public function test_checkout_is_never_started_with_an_invalid_price(array $override, string $expected): void
    {
        $stripe = $this->fakeStripe($this->price($override));
        config(['cashier.secret' => 'sk_test_fake', 'mailclub.stripe_price_id' => 'price_fake']);

        try {
            app(SubscriptionGateway::class)->checkoutUrl(User::factory()->create());
            $this->fail('El Checkout no debe iniciarse con un Price inválido.');
        } catch (CommerceConfigurationException $exception) {
            $this->assertStringContainsString($expected, $exception->getMessage());
        }

        $this->assertSame([], $stripe->sessionsCreated, 'No se creó ninguna sesión de Checkout.');
        $this->assertSame(0, $stripe->customersCreated);
    }

    public function test_a_missing_price_is_reported_clearly_and_blocks_checkout(): void
    {
        $this->fakeStripe(null);
        config(['cashier.secret' => 'sk_test_fake', 'mailclub.stripe_price_id' => 'price_missing']);

        $inspection = app(SubscriptionGateway::class)->inspectPrice();
        $this->assertStringContainsString('no existe', $inspection['problems'][0]);
        $this->assertStringContainsString('PROBLEMAS', app(SubscriptionGateway::class)->priceSummary($inspection));

        $this->expectException(CommerceConfigurationException::class);
        app(SubscriptionGateway::class)->checkoutUrl(User::factory()->create());
    }

    public function test_valid_price_creates_a_subscription_checkout_session_for_the_authenticated_customer(): void
    {
        $stripe = $this->fakeStripe($this->price());
        config(['cashier.secret' => 'sk_test_fake', 'mailclub.stripe_price_id' => 'price_fake']);
        $user = User::factory()->create();

        $url = app(SubscriptionGateway::class)->checkoutUrl($user);

        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_fake', $url);
        $this->assertSame('cus_fake', $user->fresh()->stripe_id);
        $session = $stripe->sessionsCreated[0];
        $this->assertSame('subscription', $session['mode']);
        $this->assertSame('cus_fake', $session['customer']);
        $this->assertSame('price_fake', $session['line_items'][0]['price']);
        $this->assertSame('mail-club', $session['subscription_data']['metadata']['type']);
        $this->assertSame(route('account.mailclub').'?checkout=success', $session['success_url']);
    }

    public function test_price_summary_warns_when_the_displayed_price_does_not_match_stripe(): void
    {
        $this->fakeStripe($this->price(['unit_amount' => 1500]));
        config(['cashier.secret' => 'sk_test_fake', 'mailclub.stripe_price_id' => 'price_fake']);
        MailClubSetting::current()->update(['price_label' => '10 € / mes']);

        $summary = app(SubscriptionGateway::class)->priceSummary();

        $this->assertStringContainsString('15,00 EUR cada month', $summary);
        $this->assertStringContainsString('no menciona este importe', $summary);
    }

    public function test_a_subscriber_with_a_pending_payment_cannot_open_a_second_checkout(): void
    {
        [$user] = $this->subscriber('past_due');
        config(['mailclub.stripe_price_id' => 'price_fake']);
        MailClubSetting::current()->update(['is_active' => true]);
        $this->mock(SubscriptionGateway::class)->shouldNotReceive('checkoutUrl');

        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])
            ->assertRedirect(route('account.mailclub'))
            ->assertSessionHasErrors('subscription');
    }

    public function test_an_invalid_price_shows_a_controlled_error_to_the_customer(): void
    {
        $user = User::factory()->create();
        Address::query()->create($this->address($user));
        config(['mailclub.stripe_price_id' => 'price_fake']);
        MailClubSetting::current()->update(['is_active' => true]);
        $this->mock(SubscriptionGateway::class)->shouldReceive('checkoutUrl')->andThrow(new CommerceConfigurationException('Price de Stripe no válido: interno'));

        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])->assertSessionHasErrors('subscription');
        $this->assertStringNotContainsString('interno', (string) session('errors')->first('subscription'));
        $this->assertStringContainsString('problema de configuración', (string) session('errors')->first('subscription'));
    }

    public function test_customer_portal_is_opened_only_for_the_authenticated_owner(): void
    {
        [$owner] = $this->subscriber('active');
        [$other] = $this->subscriber('active');
        $this->mock(SubscriptionGateway::class)->shouldReceive('portalUrl')->once()
            ->with(\Mockery::on(fn ($arg) => $arg->is($owner)))
            ->andReturn('https://billing.stripe.com/p/session/test_portal');

        $this->post(route('account.mailclub.portal'))->assertRedirect(route('login'));
        $this->actingAs($owner)->post(route('account.mailclub.portal'), ['user_id' => $other->getKey(), 'customer' => $other->stripe_id])
            ->assertRedirect('https://billing.stripe.com/p/session/test_portal');
    }

    // ——— Webhooks ———

    public function test_deleted_event_cancels_the_subscription_even_if_the_payload_status_is_stale(): void
    {
        [$user, $subscription] = $this->subscriber('active');

        $this->stripeEvent($this->event('evt_del', 'customer.subscription.deleted', $this->subscriptionObject($user, $subscription, ['status' => 'active']), 5000))->assertOk();

        $this->assertSame('canceled', $subscription->fresh()->stripe_status);
        $this->assertFalse($user->hasActiveMailClubSubscription());
    }

    public function test_period_end_is_read_from_the_subscription_item_in_recent_api_versions(): void
    {
        [$user, $subscription] = $this->subscriber('active');
        $end = now()->addMonth()->timestamp;
        $object = $this->subscriptionObject($user, $subscription);
        $object['items']['data'][0]['current_period_end'] = $end;

        $this->stripeEvent($this->event('evt_item_end', 'customer.subscription.updated', $object, 2000))->assertOk();

        $this->assertSame($end, $subscription->fresh()->current_period_end->timestamp);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function invoiceSubscriptionFormats(): array
    {
        return [
            'legacy invoice.subscription' => [['subscription' => 'sub_audit']],
            'api reciente parent.subscription_details' => [['parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_audit']]]],
            'linea de factura' => [['lines' => ['data' => [['parent' => ['subscription_item_details' => ['subscription' => 'sub_audit']], 'period' => ['start' => 1700000000, 'end' => 1702592000]]]]]],
        ];
    }

    /**
     * @param  array<string, mixed>  $subscriptionFields
     */
    #[DataProvider('invoiceSubscriptionFormats')]
    public function test_invoices_are_linked_to_their_subscription_in_every_stripe_format(array $subscriptionFields): void
    {
        [$user, $subscription] = $this->subscriber('active', 'sub_audit');
        $invoice = $subscriptionFields + [
            'id' => 'in_audit', 'customer' => $user->stripe_id, 'currency' => 'eur', 'amount_paid' => 1000,
            'status_transitions' => ['paid_at' => 1700000000],
        ];

        $this->stripeEvent($this->event('evt_inv_fmt', 'invoice.paid', $invoice))->assertOk();

        $payment = MailClubPayment::query()->where('stripe_invoice_id', 'in_audit')->firstOrFail();
        $this->assertSame($subscription->stripe_id, $payment->stripe_subscription_id);
        $this->assertSame($user->getKey(), $payment->user_id);
        $this->actingAs($user)->get(route('account.mailclub'))->assertOk()->assertSee('Cobrado');
    }

    public function test_subscription_events_never_touch_orders_and_subscription_checkouts_never_confirm_one(): void
    {
        config(['cashier.webhook.secret' => 'whsec_test']);
        [$user, $subscription] = $this->subscriber('active');
        $order = Order::query()->create([
            'number' => 'RMA-AUDIT-1', 'email' => 'x@example.test', 'status' => OrderStatus::Pending, 'currency' => 'EUR',
            'subtotal_cents' => 1000, 'shipping_cents' => 0, 'tax_cents' => 0, 'total_cents' => 1000,
            'shipping_address_snapshot' => ['recipient' => 'X'], 'billing_address_snapshot' => ['recipient' => 'X'],
        ]);

        $this->stripeEvent($this->event('evt_cs_sub', 'checkout.session.completed', [
            'id' => 'cs_sub', 'mode' => 'subscription', 'payment_status' => 'paid', 'amount_total' => 1000, 'currency' => 'eur',
            'metadata' => ['order_id' => (string) $order->getKey()],
        ]))->assertOk();
        $this->stripeEvent($this->event('evt_sub_meta', 'customer.subscription.updated', $this->subscriptionObject($user, $subscription, ['metadata' => ['type' => 'mail-club', 'order_id' => (string) $order->getKey()]]), 3000))->assertOk();

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertSame(0, $order->payment()->count());
        $this->assertSame(0, $order->reservations()->count());
    }

    public function test_a_failure_while_processing_leaves_the_event_unprocessed_so_stripe_retries(): void
    {
        [$user, $subscription] = $this->subscriber('active');
        $this->mock(SubscriptionSync::class)->shouldReceive('syncSubscription')->andThrow(new \RuntimeException('base de datos caída'));

        $this->stripeEvent($this->event('evt_fail', 'customer.subscription.updated', $this->subscriptionObject($user, $subscription), 2000))
            ->assertStatus(500);

        $this->assertSame(0, WebhookEvent::query()->where('event_id', 'evt_fail')->whereNotNull('processed_at')->count());
        $this->assertSame(0, WebhookEvent::query()->where('event_id', 'evt_fail')->count(), 'La transacción revierte el registro del evento.');
    }

    public function test_webhook_without_secret_or_with_garbage_payload_is_rejected(): void
    {
        $this->call('POST', route('payments.stripe.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(503);

        config(['cashier.webhook.secret' => 'whsec_test']);
        $this->call('POST', route('payments.stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't=1,v1=x',
        ], 'no-es-json')->assertStatus(400);
    }

    public function test_csp_allows_form_redirects_to_stripe_checkout_and_billing_portal(): void
    {
        $csp = $this->get(route('home'))->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('form-action', $csp);
        $this->assertStringContainsString('https://checkout.stripe.com', $csp);
        $this->assertStringContainsString('https://billing.stripe.com', $csp);
    }

    public function test_csrf_exemption_is_limited_to_the_webhook_routes(): void
    {
        $excluded = app(VerifyCsrfToken::class)->getExcludedPaths();

        $this->assertEqualsCanonicalizing(['pagos/stripe/webhook', 'pagos/paypal/webhook'], $excluded);
        $this->assertSame('pagos/stripe/webhook', ltrim(parse_url(route('payments.stripe.webhook'), PHP_URL_PATH), '/'));
    }

    // ——— Helpers ———

    /**
     * @return array{0: User, 1: Subscription}
     */
    private function subscriber(string $status, ?string $stripeId = null): array
    {
        static $counter = 0;
        $counter++;
        $user = User::factory()->create(['stripe_id' => 'cus_audit_'.$counter]);
        Address::query()->create($this->address($user));
        $subscription = Subscription::query()->create([
            'user_id' => $user->getKey(), 'type' => 'mail-club', 'stripe_id' => $stripeId ?? 'sub_audit_'.$counter,
            'stripe_status' => $status, 'stripe_price' => 'price_fake',
        ]);

        return [$user, $subscription];
    }

    /**
     * @return array<string, mixed>
     */
    private function address(User $user): array
    {
        return [
            'user_id' => $user->getKey(), 'type' => 'shipping', 'recipient' => 'Persona', 'line_1' => 'Calle 1',
            'city' => 'Madrid', 'region_code' => 'MD', 'postal_code' => '28001', 'country_code' => 'ES', 'is_default' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    private function price(array $override = []): Price
    {
        return Price::constructFrom($override + [
            'id' => 'price_fake', 'object' => 'price', 'active' => true, 'type' => 'recurring', 'currency' => 'eur',
            'unit_amount' => 1000, 'billing_scheme' => 'per_unit',
            'recurring' => ['interval' => 'month', 'interval_count' => 1, 'usage_type' => 'licensed'],
        ]);
    }

    /**
     * Sustituye el StripeClient que usa Cashier por un doble que registra lo que se le pide.
     */
    private function fakeStripe(?Price $price): object
    {
        $stripe = new class($price)
        {
            public array $sessionsCreated = [];

            public int $customersCreated = 0;

            public object $prices;

            public object $customers;

            public object $checkout;

            public function __construct(?Price $price)
            {
                $self = $this;
                $this->prices = new class($price)
                {
                    public function __construct(private ?Price $price) {}

                    public function retrieve(string $id)
                    {
                        if (! $this->price) {
                            $exception = new InvalidRequestException("No such price: '{$id}'");
                            $exception->setHttpStatus(404);

                            throw $exception;
                        }

                        return $this->price;
                    }
                };
                $this->customers = new class($self)
                {
                    public function __construct(private object $root) {}

                    public function create(array $params = [])
                    {
                        $this->root->customersCreated++;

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
                $this->checkout = new class($self)
                {
                    public object $sessions;

                    public function __construct(object $root)
                    {
                        $this->sessions = new class($root)
                        {
                            public function __construct(private object $root) {}

                            public function create(array $params = [], $options = null)
                            {
                                $this->root->sessionsCreated[] = $params;

                                return Session::constructFrom(['id' => 'cs_test_fake', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_fake']);
                            }
                        };
                    }
                };
            }
        };

        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $stripe;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function subscriptionObject(User $user, Subscription $subscription, array $overrides = []): array
    {
        return $overrides + [
            'id' => $subscription->stripe_id, 'object' => 'subscription', 'customer' => $user->stripe_id, 'status' => 'active',
            'metadata' => ['type' => 'mail-club'], 'cancel_at_period_end' => false,
            'items' => ['object' => 'list', 'data' => [['id' => 'si_audit', 'quantity' => 1, 'price' => ['id' => 'price_fake', 'product' => 'prod_fake']]]],
        ];
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    private function event(string $id, string $type, array $object, int $created = 1000): array
    {
        return [
            'id' => $id, 'object' => 'event', 'api_version' => '2025-03-31.basil', 'created' => 1_800_000_000 + $created,
            'data' => ['object' => $object], 'livemode' => false, 'pending_webhooks' => 1, 'type' => $type,
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function stripeEvent(array $event): TestResponse
    {
        config(['cashier.webhook.secret' => 'whsec_test']);
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        return $this->call('POST', route('payments.stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    }
}
