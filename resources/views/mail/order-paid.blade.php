<!DOCTYPE html>
<html lang="es">
<body style="font-family: Arial, sans-serif; color: #222;">
    @if ($forAdmin)
        <h1>Nuevo pedido pagado {{ $order->number }}</h1>
        <p>Cliente: {{ $order->email }}</p>
    @else
        <h1>Gracias por tu compra</h1>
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
</body>
</html>
