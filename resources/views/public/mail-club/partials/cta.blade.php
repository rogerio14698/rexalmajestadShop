{{-- Llamada a la acción única: respeta el estado comercial y la sesión; el precio real lo fija Stripe. --}}
<div class="mailclub-cta mailclub-cta--{{ $variant }}">
    @if ($liveSubscription ?? null)
        @if ($liveSubscription->onGracePeriod())
            <p class="mailclub-cta__closed">Tu suscripción termina el {{ $liveSubscription->ends_at->format('d/m/Y') }}.</p>
            <a class="button" href="{{ route('account.mailclub') }}">Reanudar o gestionar mi suscripción</a>
        @else
            <a class="button" href="{{ route('account.mailclub') }}">Gestionar mi suscripción</a>
        @endif
    @elseif ($canSubscribe ?? false)
        @auth
            <form method="POST" action="{{ route('mailclub.subscribe') }}">
                @csrf
                <x-button type="submit">Suscribirme · {{ $settings->price_label }}</x-button>
            </form>
        @else
            <a class="button" href="{{ route('login') }}">Inicia sesión para suscribirte</a>
        @endauth
    @else
        <p class="mailclub-cta__closed">Las suscripciones están cerradas por ahora.</p>
    @endif
</div>
