<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Mail\OrderPaid;
use App\Models\Artwork;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\ShippingZone;
use App\Models\TaxRate;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\InvoiceService;
use App\Services\OrderPaymentProcessor;
use App\Services\OrderRefundService;
use App\Services\StripeCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Tests\TestCase;

class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_reservation_window_always_covers_stripe_minimum_session_duration(): void
    {
        $this->assertGreaterThanOrEqual(35, config('commerce.stock_reservation_minutes'));
    }

    public function test_paid_order_emails_keep_order_details_and_brand_colours(): void
    {
        [$order] = $this->pendingStripeOrder('cs_test_email');

        foreach ([false, true] as $forAdmin) {
            $html = (new OrderPaid($order, $forAdmin))->render();
            $this->assertStringContainsString('#1f2a9e', $html);
            $this->assertStringContainsString('#f4efe6', $html);
            $this->assertStringContainsString($order->number, $html);
            $this->assertStringContainsString($forAdmin ? 'Nuevo pedido pagado' : 'Gracias por tu compra', $html);
        }
    }

    public function test_stripe_checkout_keeps_cart_and_a_retry_does_not_collide_with_previous_reservation(): void
    {
        $artwork = $this->unitStockArtwork();
        $this->configureSpanishRates();
        $this->mockStripeSessions(['cs_test_1', 'cs_test_2']);

        $this->post(route('cart.add', ['artwork' => $artwork]), ['quantity' => 1]);
        $this->post(route('checkout.store'), $this->checkoutPayload())
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

        $first = Order::query()->firstOrFail();
        $this->assertSame(1, CartItem::query()->count());
        $this->assertSame('pending', $first->payment->status);
        $this->assertSame($first->cart_id, Cart::query()->firstOrFail()->getKey());

        $this->post(route('checkout.store'), $this->checkoutPayload())
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_2');

        $this->assertSame(OrderStatus::Cancelled, $first->fresh()->status);
        $this->assertSame(1, Order::query()->where('status', OrderStatus::Pending)->count());
    }

    public function test_checkout_to_unsupported_destination_returns_validation_error_not_500(): void
    {
        $artwork = $this->unitStockArtwork();
        $this->configureSpanishRates();

        $this->post(route('cart.add', ['artwork' => $artwork]), ['quantity' => 1]);
        $this->post(route('checkout.store'), $this->checkoutPayload(['shipping_country' => 'JP', 'payment_provider' => 'stripe']))
            ->assertSessionHasErrors('shipping_country');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_cancel_url_requires_signature_and_releases_stock_keeping_the_cart(): void
    {
        $artwork = $this->unitStockArtwork();
        $this->configureSpanishRates();
        $cart = Cart::query()->create(['guest_token' => (string) Str::uuid()]);
        $cart->items()->create(['artwork_id' => $artwork->getKey(), 'quantity' => 1]);
        $order = app(CheckoutService::class)->createPendingOrder($cart, $this->customer(), null);

        $this->get(route('checkout.cancel', ['number' => $order->number]))->assertForbidden();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);

        $this->get(URL::signedRoute('checkout.cancel', ['number' => $order->number]))
            ->assertRedirect(route('cart.show'));

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(1, app(CartService::class)->availableQuantity($artwork));
        $this->assertSame(1, $cart->items()->count());
    }

    public function test_paypal_return_captures_confirms_order_once_and_clears_cart(): void
    {
        Mail::fake();
        config(['services.paypal.client_id' => 'id', 'services.paypal.secret' => 'secret']);
        Cache::flush();
        [$order, $cart] = $this->pendingPaypalOrder();
        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/capture' => Http::response($this->paypalCapture($order, $order->total_cents)),
        ]);

        $url = route('payments.paypal.return', ['number' => $order->number, 'token' => 'PAYPAL-ORDER-1']);
        $this->get($url)->assertRedirect(route('checkout.success'));
        $this->get($url)->assertRedirect(route('checkout.success'));

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame('paid', $order->payment->status);
        $this->assertSame(0, $cart->items()->count());
        Http::assertSentCount(2);
        Mail::assertSent(OrderPaid::class, fn (OrderPaid $mail) => $mail->hasTo('buyer@example.test'));
    }

    public function test_paypal_return_with_wrong_token_is_forbidden(): void
    {
        [$order] = $this->pendingPaypalOrder();

        $this->get(route('payments.paypal.return', ['number' => $order->number, 'token' => 'OTHER']))->assertForbidden();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_paypal_capture_with_mismatched_amount_is_refunded_and_order_stays_unpaid(): void
    {
        config(['services.paypal.client_id' => 'id', 'services.paypal.secret' => 'secret']);
        Cache::flush();
        [$order] = $this->pendingPaypalOrder();
        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/capture' => Http::response($this->paypalCapture($order, 1)),
            '*/refund' => Http::response(['id' => 'REF-1', 'status' => 'COMPLETED']),
        ]);

        $this->get(route('payments.paypal.return', ['number' => $order->number, 'token' => 'PAYPAL-ORDER-1']))
            ->assertSessionHasErrors('payment');

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/payments/captures/CAP-1/refund'));
    }

    public function test_stripe_success_page_confirms_a_paid_session_verified_with_stripe(): void
    {
        Mail::fake();
        [$order, $cart] = $this->pendingStripeOrder('cs_test_paid');
        $this->mock(StripeCheckoutService::class)
            ->shouldReceive('retrieveSession')->with('cs_test_paid')->andReturn(Session::constructFrom([
                'id' => 'cs_test_paid',
                'payment_status' => 'paid',
                'amount_total' => $order->total_cents,
                'currency' => 'eur',
                'payment_intent' => 'pi_test_paid',
            ]));

        $this->get(route('checkout.success', ['session_id' => 'cs_test_paid']))->assertOk();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(0, $cart->items()->count());
    }

    public function test_stripe_success_page_does_not_confirm_an_unpaid_session(): void
    {
        [$order] = $this->pendingStripeOrder('cs_test_unpaid');
        $this->mock(StripeCheckoutService::class)
            ->shouldReceive('retrieveSession')->andReturn(Session::constructFrom([
                'id' => 'cs_test_unpaid',
                'payment_status' => 'unpaid',
                'amount_total' => $order->total_cents,
                'currency' => 'eur',
            ]));

        $this->get(route('checkout.success', ['session_id' => 'cs_test_unpaid']))->assertOk();

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_expired_stripe_session_webhook_releases_the_reservation(): void
    {
        config(['cashier.webhook.secret' => 'whsec_test']);
        [$order] = $this->pendingStripeOrder('cs_test_exp');
        $payload = json_encode([
            'id' => 'evt_expired', 'object' => 'event', 'api_version' => '2025-03-31.basil', 'created' => time(),
            'data' => ['object' => ['id' => 'cs_test_exp', 'object' => 'checkout.session', 'metadata' => ['order_id' => (string) $order->getKey()]]],
            'livemode' => false, 'pending_webhooks' => 1, 'type' => 'checkout.session.expired',
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        $this->call('POST', route('payments.stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload)->assertOk();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_duplicate_confirmation_after_order_progressed_is_still_accepted_and_not_refunded(): void
    {
        [$order] = $this->pendingStripeOrder('cs_test_dup');
        $processor = app(OrderPaymentProcessor::class);
        $this->assertTrue($processor->confirm($order, 'stripe', 'cs_test_dup', $order->total_cents, 'EUR'));
        $order->fresh()->update(['status' => OrderStatus::Shipped]);

        $this->assertTrue($processor->confirm($order->fresh(), 'stripe', 'cs_test_dup', $order->total_cents, 'EUR'));
        $this->assertFalse($processor->confirm($order->fresh(), 'paypal', 'PP-OTHER', $order->total_cents, 'EUR'));
    }

    public function test_invoice_failure_does_not_roll_back_a_verified_payment(): void
    {
        [$order] = $this->pendingStripeOrder('cs_test_inv');
        $invoices = \Mockery::mock(InvoiceService::class);
        $invoices->shouldReceive('issuerConfigured')->andReturn(true);
        $invoices->shouldReceive('issueForOrder')->andThrow(ValidationException::withMessages(['invoice' => 'x']));
        $this->app->instance(InvoiceService::class, $invoices);

        $this->assertTrue(app(OrderPaymentProcessor::class)->confirm($order, 'stripe', 'cs_test_inv', $order->total_cents, 'EUR'));
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_full_stripe_refund_restocks_and_marks_order_and_payment_refunded(): void
    {
        [$order, , $artwork] = $this->pendingStripeOrder('cs_test_refund');
        app(OrderPaymentProcessor::class)->confirm($order, 'stripe', 'cs_test_refund', $order->total_cents, 'EUR', ['payment_intent' => 'pi_refund']);
        $this->assertSame(0, $artwork->fresh()->stock);
        $this->mock(StripeCheckoutService::class)
            ->shouldReceive('refundPaymentIntent')->once()->with('pi_refund', $order->number);

        app(OrderRefundService::class)->refund($order, true, 'Desistimiento');

        $this->assertSame(OrderStatus::Refunded, $order->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->payment->status);
        $this->assertSame(1, $artwork->fresh()->stock);
        $this->assertFalse($artwork->fresh()->is_sold);
    }

    public function test_pending_order_cannot_be_refunded(): void
    {
        [$order] = $this->pendingStripeOrder('cs_test_nopay');

        $this->expectException(ValidationException::class);
        app(OrderRefundService::class)->refund($order, true, 'x');
    }

    public function test_cashier_default_webhook_route_is_not_registered(): void
    {
        $this->post('/stripe/webhook')->assertNotFound();
    }

    /**
     * @return array{0: Order, 1: Cart, 2: Artwork}
     */
    private function pendingStripeOrder(string $sessionId): array
    {
        $artwork = $this->unitStockArtwork();
        $this->configureSpanishRates();
        $cart = Cart::query()->create(['guest_token' => (string) Str::uuid()]);
        $cart->items()->create(['artwork_id' => $artwork->getKey(), 'quantity' => 1]);
        $order = app(CheckoutService::class)->createPendingOrder($cart, $this->customer(), null);
        $order->payment()->create([
            'provider' => 'stripe', 'provider_reference' => $sessionId, 'status' => 'pending',
            'amount_cents' => $order->total_cents, 'currency' => 'EUR',
        ]);

        return [$order, $cart, $artwork];
    }

    /**
     * @return array{0: Order, 1: Cart}
     */
    private function pendingPaypalOrder(): array
    {
        [$order, $cart] = $this->pendingStripeOrder('unused');
        $order->payment()->update(['provider' => 'paypal', 'provider_reference' => 'PAYPAL-ORDER-1']);

        return [$order->fresh(), $cart];
    }

    /**
     * @return array<string, mixed>
     */
    private function paypalCapture(Order $order, int $cents): array
    {
        return ['id' => 'PAYPAL-ORDER-1', 'status' => 'COMPLETED', 'purchase_units' => [[
            'invoice_id' => $order->number,
            'payments' => ['captures' => [[
                'id' => 'CAP-1', 'status' => 'COMPLETED',
                'amount' => ['currency_code' => 'EUR', 'value' => number_format($cents / 100, 2, '.', '')],
            ]]],
        ]]];
    }

    /**
     * @param  list<string>  $ids
     */
    private function mockStripeSessions(array $ids): void
    {
        $mock = $this->mock(StripeCheckoutService::class);

        foreach ($ids as $id) {
            $mock->shouldReceive('createSession')->once()->andReturn((object) [
                'id' => $id,
                'url' => 'https://checkout.stripe.com/c/pay/'.$id,
            ])->globally()->ordered();
        }
    }

    private function unitStockArtwork(): Artwork
    {
        return Artwork::factory()->create(['price_cents' => 10000, 'stock' => 1]);
    }

    private function configureSpanishRates(): void
    {
        foreach (['original_art', 'shipping'] as $taxClass) {
            TaxRate::query()->create([
                'country_code' => 'ES', 'region_code' => null, 'tax_class' => $taxClass,
                'rate_basis_points' => 2100, 'valid_from' => now()->subYear()->toDateString(), 'is_active' => true,
            ]);
        }

        ShippingZone::query()->create([
            'name' => 'España', 'country_codes' => ['ES'], 'region_codes' => null, 'is_active' => true,
        ])->rates()->create([
            'min_weight_grams' => 0, 'max_weight_grams' => 10000, 'price_cents' => 500, 'currency' => 'EUR', 'is_active' => true,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function customer(): array
    {
        return [
            'email' => 'buyer@example.test',
            'shipping_recipient' => 'Persona compradora', 'shipping_line_1' => 'Calle de prueba 1',
            'shipping_city' => 'Madrid', 'shipping_region' => 'MD', 'shipping_postal_code' => '28001', 'shipping_country' => 'ES',
            'billing_recipient' => 'Persona compradora', 'billing_line_1' => 'Calle de prueba 1',
            'billing_city' => 'Madrid', 'billing_region' => 'MD', 'billing_postal_code' => '28001', 'billing_country' => 'ES',
        ];
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function checkoutPayload(array $overrides = []): array
    {
        return array_merge($this->customer(), ['payment_provider' => 'stripe', 'billing_same' => '1'], $overrides);
    }
}
