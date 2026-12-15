<!DOCTYPE html>
<html lang="es">
<body style="margin: 0; padding: 24px; background-color: #f4efe6; font-family: Arial, sans-serif; color: #1c1c24; line-height: 1.5;">
    <div style="max-width: 570px; margin: 0 auto;">
        <p style="color: #1f2a9e; font-size: 19px; font-weight: bold;">Rexalmajestad</p>
        <div style="padding: 24px; background-color: #fffdf9; border: 1px solid #d7ddf6;">
            @if ($forAdmin)
                <h1 style="color: #1f2a9e;">Nuevo pedido pagado {{ $order->number }}</h1>
                <p>Cliente: {{ $order->email }}</p>
            @else
                <h1 style="color: #1f2a9e;">Gracias por tu compra</h1>
                <p>Hemos recibido y verificado el pago de tu pedido <strong>{{ $order->number }}</strong>.</p>
            @endif
            <ul>
                @foreach ($order->items as $item)
                    <li>{{ $item->title }} × {{ $item->quantity }} — {{ number_format($item->total_cents / 100, 2, ',', '.') }} {{ $order->currency }}</li>
                @endforeach
            </ul>
            <p><strong>Total: {{ number_format($order->total_cents / 100, 2, ',', '.') }} {{ $order->currency }}</strong> (IVA: {{ number_format($order->tax_cents / 100, 2, ',', '.') }} {{ $order->currency }})</p>
            <p>Envío a: {{ implode(', ', array_filter($order->shipping_address_snapshot)) }}</p>
            @unless ($forAdmin)
                <p>Te avisaremos cuando el pedido salga de camino.</p>
            @endunless
        </div>
    </div>
</body>
</html>
