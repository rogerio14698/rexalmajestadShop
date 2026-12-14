<x-app title="Mis ediciones | Rexalmajestad">
    <section class="account-page" aria-labelledby="mc-editions-title">
        <header>
            <h1 id="mc-editions-title">Mis ediciones</h1>
        </header>

        <x-account-navigation :breadcrumbs="['Mail Club' => route('account.mailclub'), 'Mis ediciones' => '']" />

        @forelse ($shipments as $shipment)
            @php($contents = $contentsFor($shipment->edition))
            <article class="account-privacy-box mailclub-shipment">
                <h2>{{ $shipment->edition->title }}</h2>
                <p>{{ $shipment->edition->periodLabel() }}</p>
                <dl class="mailclub-facts">
                    <div><dt>Estado</dt><dd>{{ $shipment->status->label() }}</dd></div>
                    @if ($shipment->shipped_at)
                        <div><dt>Fecha de envío</dt><dd>{{ $shipment->shipped_at->format('d/m/Y') }}</dd></div>
                    @endif
                    @if ($shipment->carrier)
                        <div><dt>Transporte</dt><dd>{{ $shipment->carrier }}</dd></div>
                    @endif
                    @if ($shipment->tracking_number)
                        <div><dt>Seguimiento</dt><dd>{{ $shipment->tracking_number }}</dd></div>
                    @endif
                </dl>
                @if ($contents->isNotEmpty())
                    <h3>Contenido exclusivo</h3>
                    <ul class="mailclub-list">
                        @foreach ($contents as $content)
                            <li>
                                <a class="text-link" href="{{ route('account.mailclub.content', $content) }}" @if ($content->file_path === null) target="_blank" rel="noopener noreferrer" @endif>{{ $content->title }}</a>
                                @if ($content->description) — {{ $content->description }} @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @empty
            <p>Todavía no tienes ediciones asignadas. Cuando la tienda prepare tu primer envío aparecerá aquí.</p>
        @endforelse
    </section>
</x-app>
