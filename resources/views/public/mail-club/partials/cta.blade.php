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
            @if ($notice = $settings->cutoffNotice())
                <p class="mailclub-cta__closed">{{ $notice }}</p>
            @endif
            <form method="POST" action="{{ route('mailclub.subscribe') }}">
                @csrf
                <label class="mailclub-cta__terms">
                    <input type="checkbox" name="accept_terms" value="1" required @checked(old('accept_terms'))>
                    He leído y acepto las <a href="{{ route('legal.page', 'envios') }}" target="_blank" rel="noopener">condiciones de envío</a>
                    y las <a href="{{ route('legal.page', 'compra-y-devoluciones') }}" target="_blank" rel="noopener">condiciones de compra</a>.
                    Los envíos se hacen por correo ordinario y no se hace cargo de los extraviados.
                </label>
                @error('accept_terms')
                    <p class="mailclub-cta__closed" role="alert">{{ $message }}</p>
                @enderror
                <x-button type="submit">Suscribirme · {{ $settings->price_label }}</x-button>
            </form>

        @else
            <a class="button" href="{{ route('login') }}">Inicia sesión para suscribirte</a>
        @endauth
    @else
        <p class="mailclub-cta__closed">Las suscripciones están cerradas por ahora.</p>
    @endif
</div>
