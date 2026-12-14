<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\CommerceConfigurationException;
use App\Models\Order;
use App\Models\Payment;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderPaymentProcessor;
use App\Services\PaypalOrdersService;
use App\Services\StripeCheckoutService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Stripe\Exception\ApiErrorException;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly CheckoutService $checkoutService,
        private readonly StripeCheckoutService $stripeCheckoutService,
        private readonly PaypalOrdersService $paypalOrdersService,
        private readonly OrderPaymentProcessor $paymentProcessor,
    ) {}

    public function show(Request $request): View
    {
        $cart = $this->cartService->forRequest($request)->load('items');

        abort_if($cart->items->isEmpty(), 404);

        return view('public.shop.checkout', compact('cart'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'payment_provider' => ['required', 'in:stripe,paypal'],
            'shipping_recipient' => ['required', 'string', 'max:255'],
            'shipping_line_1' => ['required', 'string', 'max:255'],
            'shipping_line_2' => ['nullable', 'string', 'max:255'],
            'shipping_city' => ['required', 'string', 'max:120'],
            'shipping_region' => ['required', 'string', 'max:32'],
            'shipping_postal_code' => ['required', 'string', 'max:20'],
            'shipping_country' => ['required', 'string', 'size:2'],
            'shipping_tax_id' => ['nullable', 'string', 'max:40'],
            'billing_same' => ['nullable', 'boolean'],
            'billing_recipient' => ['required_unless:billing_same,1', 'nullable', 'string', 'max:255'],
            'billing_line_1' => ['required_unless:billing_same,1', 'nullable', 'string', 'max:255'],
            'billing_line_2' => ['nullable', 'string', 'max:255'],
            'billing_city' => ['required_unless:billing_same,1', 'nullable', 'string', 'max:120'],
            'billing_region' => ['required_unless:billing_same,1', 'nullable', 'string', 'max:32'],
            'billing_postal_code' => ['required_unless:billing_same,1', 'nullable', 'string', 'max:20'],
            'billing_country' => ['required_unless:billing_same,1', 'nullable', 'string', 'size:2'],
            'billing_tax_id' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'size:0'],
        ]);

        if ($request->boolean('billing_same')) {
            foreach (['recipient', 'line_1', 'line_2', 'city', 'region', 'postal_code', 'country', 'tax_id'] as $field) {
                $data['billing_'.$field] = $data['shipping_'.$field] ?? null;
            }
        }

        try {
            $order = $this->checkoutService->createPendingOrder(
                $this->cartService->forRequest($request),
                $data,
                $request->user()?->getKey(),
            );

            if ($data['payment_provider'] === 'stripe') {
                $session = $this->stripeCheckoutService->createSession($order);
                $paymentUrl = $session->url;
                $providerReference = $session->id;
            } else {
                $paypalOrder = $this->paypalOrdersService->createOrder($order);
                $paymentUrl = collect($paypalOrder['links'] ?? [])
                    ->firstWhere('rel', 'approve')['href'] ?? null;
                $providerReference = $paypalOrder['id'] ?? null;
            }

            if (! is_string($paymentUrl) || ! is_string($providerReference)) {
                throw new RuntimeException('El proveedor no devolvió un enlace de pago válido.');
            }

            $parts = parse_url($paymentUrl);
            $allowedHosts = $data['payment_provider'] === 'stripe'
                ? ['checkout.stripe.com']
                : ['www.paypal.com', 'www.sandbox.paypal.com'];

            if (($parts['scheme'] ?? null) !== 'https'
                || ! in_array(strtolower($parts['host'] ?? ''), $allowedHosts, true)) {
                throw new RuntimeException('El proveedor devolvió un dominio de pago no autorizado.');
            }

            $order->payment()->create([
                'provider' => $data['payment_provider'],
                'provider_reference' => $providerReference,
                'status' => 'pending',
                'amount_cents' => $order->total_cents,
                'currency' => $order->currency,
            ]);

            return Redirect::away($paymentUrl);
        } catch (CommerceConfigurationException $exception) {
            if (isset($order)) {
                $this->checkoutService->cancelAndRelease($order);
            }

            throw ValidationException::withMessages(['shipping_country' => $exception->getMessage()]);
        } catch (ApiErrorException|RequestException|RuntimeException $exception) {
            if (isset($order)) {
                $this->checkoutService->cancelAndRelease($order);
            }

            report($exception);

            throw ValidationException::withMessages([
                'payment' => 'No se pudo iniciar el pago con el proveedor seleccionado. Inténtalo de nuevo o elige otro método.',
            ]);
        }
    }

    public function success(Request $request): View
    {
        $sessionId = $request->query('session_id');

        if (is_string($sessionId) && str_starts_with($sessionId, 'cs_')) {
            $this->confirmStripeSession($sessionId);
        }

        return view('public.shop.success');
    }

    public function cancel(string $number): RedirectResponse
    {
        $order = Order::query()->where('number', $number)->with('payment')->firstOrFail();

        if ($order->status === OrderStatus::Pending) {
            if ($order->payment?->provider === 'stripe') {
                try {
                    $this->stripeCheckoutService->expireSession((string) $order->payment->provider_reference);
                } catch (ApiErrorException|RuntimeException $exception) {
                    report($exception);
                }
            }

            $this->checkoutService->cancelAndRelease($order);
        }

        return redirect()->route('cart.show')->with('status', 'El pago se canceló. Tu carrito sigue intacto.');
    }

    public function capturePaypal(Request $request, string $number): RedirectResponse
    {
        $order = Order::query()->where('number', $number)->with('payment')->firstOrFail();
        $providerOrderId = $request->query('token');

        abort_unless(
            $order->payment?->provider === 'paypal'
            && is_string($providerOrderId)
            && hash_equals((string) $order->payment->provider_reference, $providerOrderId),
            403,
        );

        if ($order->payment->status === 'paid') {
            return redirect()->route('checkout.success');
        }

        abort_unless($order->status === OrderStatus::Pending && $order->reserve_expires_at?->isFuture(), 403);

        try {
            $capture = $this->paypalOrdersService->captureOrder($order, $providerOrderId);
        } catch (RequestException|RuntimeException $exception) {
            report($exception);
            throw ValidationException::withMessages(['payment' => 'No se pudo confirmar la captura con PayPal.']);
        }

        $captureData = data_get($capture, 'purchase_units.0.payments.captures.0');
        $confirmed = $this->paymentProcessor->confirm(
            $order,
            'paypal',
            $providerOrderId,
            (int) round(((float) data_get($captureData, 'amount.value', '0')) * 100),
            (string) data_get($captureData, 'amount.currency_code', ''),
            $capture,
        );

        if (! $confirmed) {
            // Cobrado pero no reconciliable (p. ej. stock agotado): se devuelve el dinero.
            $captureId = PaypalOrdersService::captureIdFrom($capture);

            if ($captureId === null) {
                Log::critical('PayPal capture could not be reconciled nor refunded.', ['order_id' => $order->getKey()]);
            } else {
                $this->paypalOrdersService->refundCapture($captureId, 'unreconciled-'.$order->number);
                $order->payment()->update(['status' => 'refunded']);
            }

            throw ValidationException::withMessages([
                'payment' => 'No se pudo completar el pedido y el cobro ha sido devuelto. Revisa tu carrito.',
            ]);
        }

        return redirect()->route('checkout.success');
    }

    /**
     * Comprobación servidor-a-servidor con Stripe: el webhook sigue siendo la vía principal,
     * esta evita depender de su latencia. Es idempotente con él.
     */
    private function confirmStripeSession(string $sessionId): void
    {
        try {
            $session = $this->stripeCheckoutService->retrieveSession($sessionId);
            $payment = Payment::query()
                ->where('provider', 'stripe')
                ->where('provider_reference', $sessionId)
                ->with('order')
                ->first();

            if ($payment && ($session->payment_status ?? null) === 'paid') {
                $this->paymentProcessor->confirm(
                    $payment->order,
                    'stripe',
                    $sessionId,
                    (int) ($session->amount_total ?? 0),
                    strtoupper((string) ($session->currency ?? '')),
                    $session->toArray(),
                );
            }
        } catch (ApiErrorException|RuntimeException $exception) {
            report($exception);
        }
    }
}
