@php
    $user = $subscription->owner;
    $address = app(\App\Services\MailClub\ShipmentService::class)->snapshot($user);
    $payments = \App\Models\MailClubPayment::query()->where('stripe_subscription_id', $subscription->stripe_id)->latest('id')->get();
@endphp
<div class="space-y-4">
    <p><strong>{{ $user?->name }}</strong> · {{ $user?->email }} · {{ $subscription->statusLabel() }}</p>

    <div>
        <h3 class="font-semibold">Dirección de envío actual</h3>
        @if ($address)
            <p>{{ implode(', ', array_filter($address)) }}</p>
        @else
            <p>Sin dirección de envío.</p>
        @endif
    </div>

    <div>
        <h3 class="font-semibold">Historial de pagos</h3>
        @forelse ($payments as $payment)
            <p>
                {{ ($payment->paid_at ?? $payment->created_at)->format('d/m/Y') }} ·
                {{ number_format($payment->amount_cents / 100, 2, ',', '.') }} {{ $payment->currency }} ·
                {{ $payment->status === 'paid' ? 'Cobrado' : 'Fallido' }}
            </p>
        @empty
            <p>Sin pagos registrados.</p>
        @endforelse
    </div>
</div>
