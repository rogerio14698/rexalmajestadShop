<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\URL;
use Laravel\Cashier\Cashier;
use RuntimeException;

class StripeCheckoutService
{
    public function createSession(Order $order): object
    {
        $this->assertConfigured();

        $lineItems = $order->items()
            ->where('slug', '<>', 'shipping')
            ->get()
            ->map(fn ($item) => [
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($order->currency),
                    'unit_amount' => $item->total_cents,
                    'product_data' => ['name' => $item->title],
                ],
            ])->all();

        if ($order->shipping_cents > 0) {
            $lineItems[] = [
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($order->currency),
                    'unit_amount' => $order->shipping_cents,
                    'product_data' => ['name' => 'Envío'],
                ],
            ];
        }

        return Cashier::stripe()->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => $lineItems,
            'client_reference_id' => $order->number,
            'customer_email' => $order->email,
            'metadata' => [
                'order_id' => (string) $order->getKey(),
                'order_number' => $order->number,
            ],
            // Stripe exige entre 30 minutos y 24 horas; la reserva (≥35 min) siempre cubre la sesión.
            'expires_at' => now()->addMinutes(31)->timestamp,
            'success_url' => route('checkout.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => URL::signedRoute('checkout.cancel', ['number' => $order->number]),
        ], ['idempotency_key' => 'checkout-session-'.$order->number]);
    }

    public function retrieveSession(string $sessionId): object
    {
        $this->assertConfigured();

        return Cashier::stripe()->checkout->sessions->retrieve($sessionId);
    }

    public function expireSession(string $sessionId): void
    {
        $this->assertConfigured();

        Cashier::stripe()->checkout->sessions->expire($sessionId);
    }

    public function refundUnexpectedPayment(string $paymentIntentId, string $eventId): void
    {
        $this->assertConfigured();

        Cashier::stripe()->refunds->create(
            ['payment_intent' => $paymentIntentId],
            ['idempotency_key' => 'refund-webhook-'.$eventId],
        );
    }

    public function refundPaymentIntent(string $paymentIntentId, string $orderNumber): void
    {
        $this->assertConfigured();

        Cashier::stripe()->refunds->create(
            ['payment_intent' => $paymentIntentId],
            ['idempotency_key' => 'refund-order-'.$orderNumber],
        );
    }

    private function assertConfigured(): void
    {
        if (blank(config('cashier.secret'))) {
            throw new RuntimeException('Stripe no está configurado: falta STRIPE_SECRET.');
        }
    }
}
