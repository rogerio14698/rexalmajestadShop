<x-app :title="'Mi Mail Club | Rexalmajestad'">
    <section class="account-page mailclub-account" aria-labelledby="mailclub-account-title">
        <header>
            <h1 id="mailclub-account-title">Mi {{ $settings->name }}</h1>
        </header>

        <x-account-navigation :breadcrumbs="['Mail Club' => '']" />

        @if (session('status'))
            <p class="account-status" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <p class="account-status mailclub__notice--error" role="alert">{{ $errors->first() }}</p>
        @endif
        @if ($checkoutReturned && ! $subscription?->valid())
            <p class="account-status" role="status">Estamos confirmando el pago con Stripe. La suscripción aparecerá como activa cuando Stripe lo confirme; actualiza la página en unos minutos.</p>
        @endif

        <section class="account-privacy-box" aria-labelledby="mc-summary">
            <h2 id="mc-summary">Resumen de la suscripción</h2>
            @if ($subscription)
                <dl class="mailclub-facts">
                    <div><dt>Estado</dt><dd>{{ $subscription->statusLabel() }}</dd></div>
                    <div><dt>Precio mensual</dt><dd>{{ $settings->price_label }}</dd></div>
                    <div><dt>Alta</dt><dd>{{ $subscription->created_at?->format('d/m/Y') }}</dd></div>
                    @if ($subscription->ends_at)
                        <div><dt>{{ $subscription->ends_at->isFuture() ? 'Finaliza' : 'Finalizó' }}</dt><dd>{{ $subscription->ends_at->format('d/m/Y') }}</dd></div>
                    @elseif ($subscription->current_period_end && $subscription->valid())
                        <div><dt>Próxima renovación</dt><dd>{{ $subscription->current_period_end->format('d/m/Y') }}</dd></div>
                    @endif
                    <div><dt>Último pago</dt><dd>
                        @php($lastPayment = $payments->first())
                        {{ $lastPayment ? ($lastPayment->status === 'paid' ? 'Cobrado' : 'Fallido').' · '.number_format($lastPayment->amount_cents / 100, 2, ',', '.').' '.$lastPayment->currency : 'Sin pagos registrados' }}
                    </dd></div>
                    <div><dt>Edición que te corresponde</dt><dd>
                        @if ($nextShipment)
                            {{ $nextShipment->edition->title }} · {{ $nextShipment->status->label() }}
                        @elseif ($currentEdition && $subscription->valid())
                            {{ $currentEdition->title }} · pendiente de confirmar por la tienda
                        @else
                            Por determinar
                        @endif
                    </dd></div>
                </dl>
                @if ($subscription->stripe_status === 'past_due' || $subscription->stripe_status === 'unpaid')
                    <p class="mailclub__notice mailclub__notice--error">Hay un problema con tu último pago. Actualiza tu método de pago desde el portal de facturación.</p>
                @endif
            @else
                <p>Todavía no tienes una suscripción al Mail Club.</p>
                <p><a class="button" href="{{ route('mailclub.index') }}">Conocer el Mail Club</a></p>
            @endif
        </section>

        @if ($subscription)
            <section class="account-privacy-box" aria-labelledby="mc-manage">
                <h2 id="mc-manage">Gestionar suscripción</h2>
                <p>Desde el portal seguro de Stripe puedes actualizar tu método de pago, consultar tus facturas y cancelar la suscripción.</p>
                <form method="POST" action="{{ route('account.mailclub.portal') }}">
                    @csrf
                    <x-button type="submit">Abrir portal de facturación</x-button>
                </form>
                @if ($subscription->onGracePeriod())
                    <p>Tu suscripción está cancelada pero sigue activa hasta el {{ $subscription->ends_at->format('d/m/Y') }}.</p>
                    <form method="POST" action="{{ route('account.mailclub.resume') }}">
                        @csrf
                        <x-button variant="quiet" type="submit">Reactivar suscripción</x-button>
                    </form>
                @elseif (! $subscription->valid())
                    <p>Para volver a recibir el club, <a class="text-link" href="{{ route('mailclub.index') }}">suscríbete de nuevo</a>.</p>
                @endif
                @if ($payments->isNotEmpty())
                    <h3>Pagos</h3>
                    <ul class="mailclub-list">
                        @foreach ($payments as $payment)
                            <li>
                                {{ ($payment->paid_at ?? $payment->created_at)->format('d/m/Y') }} ·
                                {{ number_format($payment->amount_cents / 100, 2, ',', '.') }} {{ $payment->currency }} ·
                                {{ $payment->status === 'paid' ? 'Cobrado' : 'Fallido' }}
                                @if ($payment->hosted_invoice_url && str_starts_with($payment->hosted_invoice_url, 'https://'))
                                    · <a class="text-link" href="{{ $payment->hosted_invoice_url }}" rel="noopener noreferrer" target="_blank">Factura</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        <section class="account-privacy-box" aria-labelledby="mc-address">
            <h2 id="mc-address">Dirección de envío</h2>
            @if ($address)
                <p>{{ implode(', ', array_filter([$address->recipient, $address->line_1, $address->line_2, $address->postal_code.' '.$address->city, $address->region_code, $address->country_code])) }}</p>
            @else
                <p>Aún no has indicado una dirección de envío.</p>
            @endif
            <p><a class="button button--quiet" href="{{ route('account.mailclub.address') }}">{{ $address ? 'Modificar dirección' : 'Añadir dirección' }}</a></p>
        </section>

        <p><a class="text-link" href="{{ route('account.mailclub.editions') }}">Ver mis ediciones y contenido exclusivo</a></p>
    </section>
</x-app>
