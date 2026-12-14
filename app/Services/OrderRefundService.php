<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Artwork;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OrderRefundService
{
    public function __construct(
        private readonly StripeCheckoutService $stripe,
        private readonly PaypalOrdersService $paypal,
        private readonly InvoiceService $invoices,
    ) {}

    /**
     * Reembolso total de un pedido pagado. Las claves de idempotencia de los proveedores
     * evitan devolver el dinero dos veces si la acción se repite.
     */
    public function refund(Order $order, bool $restock, string $reason): Order
    {
        $order = Order::query()->with('payment')->findOrFail($order->getKey());
        $payment = $order->payment;

        if (! in_array($order->status, [OrderStatus::Paid, OrderStatus::Preparing, OrderStatus::Shipped, OrderStatus::Delivered], true)
            || $payment?->status !== 'paid') {
            throw ValidationException::withMessages(['order' => 'Solo se pueden reembolsar pedidos con un pago confirmado.']);
        }

        match ($payment->provider) {
            'stripe' => $this->stripe->refundPaymentIntent($this->stripePaymentIntent($payment->metadata), $order->number),
            'paypal' => $this->paypal->refundCapture(
                PaypalOrdersService::captureIdFrom($payment->metadata)
                    ?? throw new RuntimeException('No se encontró la captura de PayPal de este pedido.'),
                'order-'.$order->number,
            ),
            default => throw new RuntimeException('Proveedor de pago desconocido.'),
        };

        return DB::transaction(function () use ($order, $restock, $reason) {
            $locked = Order::query()->lockForUpdate()->with(['items', 'invoice'])->findOrFail($order->getKey());

            if ($locked->status === OrderStatus::Refunded) {
                return $locked;
            }

            $locked->payment()->update(['status' => 'refunded']);
            $locked->update(['status' => OrderStatus::Refunded]);

            if ($restock) {
                foreach ($locked->items->whereNotNull('artwork_id') as $item) {
                    $artwork = Artwork::query()->lockForUpdate()->find($item->artwork_id);

                    if ($artwork) {
                        $artwork->update(['stock' => $artwork->stock + $item->quantity, 'is_sold' => false]);
                    }
                }
            }

            $invoice = $locked->invoice;

            if ($invoice && ! Invoice::query()->where('corrects_invoice_id', $invoice->getKey())->exists()) {
                $this->invoices->createCorrection($invoice, $reason);
            }

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private function stripePaymentIntent(?array $metadata): string
    {
        $intent = data_get($metadata, 'data.object.payment_intent') ?? data_get($metadata, 'payment_intent');

        if (! is_string($intent) || $intent === '') {
            throw new RuntimeException('No se encontró el payment intent de Stripe de este pedido.');
        }

        return $intent;
    }
}
