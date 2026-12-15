@php
    $heroImage = $settings->heroImage();
    $description = $settings->description ?: 'Correspondencia física mensual: cartas, ilustraciones y pequeños regalos en tu buzón.';
@endphp
<x-app :title="$settings->name.' | Rexalmajestad'" :description="\Illuminate\Support\Str::limit(strip_tags($description), 155)" :canonical="route('mailclub.index')">
    <article class="mailclub">
        @if (session('status'))
            <p class="account-status mailclub__notice" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <p class="mailclub__notice mailclub__notice--error" role="alert">{{ $errors->first() }}</p>
        @endif

        {{-- El sobre: la portada es la carta y su sello de precio. --}}
        <header class="mailclub-hero">
            <div class="mailclub-envelope" data-reveal>
                <p class="mailclub-envelope__stamp" aria-label="Precio: {{ $settings->price_label }}">
                    <span>{{ $settings->price_label }}</span>
                </p>
                <p class="mailclub-envelope__kicker">Correspondencia física mensual</p>
                <h1>{{ $settings->name }}</h1>
                @if ($settings->tagline)
                    <p class="mailclub-envelope__tagline">{{ $settings->tagline }}</p>
                @endif
                @if ($settings->intro_text)
                    <p class="mailclub-envelope__intro">{!! nl2br(e($settings->intro_text)) !!}</p>
                @else
                    <p class="mailclub-envelope__intro">Cada mes, una carta y pequeñas piezas hechas a mano llegan a tu buzón.</p>
                @endif
                @include('public.mail-club.partials.cta', ['variant' => 'hero'])
                <p class="mailclub-envelope__postmark" aria-hidden="true">Rexalmajestad · Mail Club</p>
            </div>
            @if ($heroImage)
                <figure class="mailclub-hero__plate">
                    <img src="{{ $heroImage['src'] }}"
                        @if ($heroImage['srcset']) srcset="{{ $heroImage['srcset'] }}" sizes="(min-width: 60rem) 40vw, 100vw" @endif
                        alt="Contenido de una edición del {{ $settings->name }}" loading="eager" fetchpriority="high" decoding="async">
                </figure>
            @endif
        </header>

        @if ($items->isNotEmpty())
            <section class="mailclub-section" aria-labelledby="mailclub-includes">
                <h2 id="mailclub-includes">¿Qué incluye?</h2>
                <ul class="mailclub-postcards">
                    @foreach ($items as $item)
                        <li class="mailclub-postcard" data-reveal>
                            @if ($item->imageUrl())
                                <img src="{{ $item->imageUrl() }}" alt="" loading="lazy" decoding="async">
                            @endif
                            <h3>{{ $item->title }}</h3>
                            @if ($item->description)
                                <p>{{ $item->description }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="mailclub-section" aria-labelledby="mailclub-current">
            <h2 id="mailclub-current">Edición actual</h2>
            @if ($currentEdition)
                <div class="mailclub-ticket" data-reveal>
                    @if ($currentEdition->coverUrl())
                        <img class="mailclub-ticket__cover" src="{{ $currentEdition->coverUrl() }}" alt="Portada de {{ $currentEdition->title }}" loading="lazy" decoding="async">
                    @endif
                    <div class="mailclub-ticket__body">
                        <p class="mailclub-ticket__period">{{ $currentEdition->periodLabel() }}</p>
                        <h3>{{ $currentEdition->title }}</h3>
                        @if ($currentEdition->summary)
                            <p>{{ $currentEdition->summary }}</p>
                        @endif
                        @if (! empty($currentEdition->contents))
                            <ul class="mailclub-list">
                                @foreach ($currentEdition->contents as $content)
                                    <li>{{ $content['title'] ?? '' }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <p class="mailclub-ticket__ship">
                            Envío: {{ $currentEdition->shipping_estimate ?: 'fecha por definir' }}
                        </p>
                        <p class="mailclub-ticket__actions">
                            <a class="text-link" href="{{ route('mailclub.edition', $currentEdition->slug) }}">Ver la edición</a>
                            @if ($currentEdition->safeVideoUrl())
                                <a class="text-link" href="{{ $currentEdition->safeVideoUrl() }}" rel="noopener noreferrer" target="_blank">Ver el vídeo</a>
                            @endif
                        </p>
                        @include('public.mail-club.partials.cta', ['variant' => 'inline'])
                    </div>
                </div>
            @else
                <p class="mailclub-empty">La próxima edición se está preparando. Pronto la verás aquí.</p>
            @endif
            <p class="mailclub-ticket__actions">
                <a class="button" href="{{ route('mailclub.archive') }}">Ver todas las ediciones</a>
            </p>
        </section>

        <section class="mailclub-section" aria-labelledby="mailclub-how">
            <h2 id="mailclub-how">Cómo funciona</h2>
            <ol class="mailclub-stubs">
                <li data-reveal><span>1</span> Crea tu cuenta.</li>
                <li data-reveal><span>2</span> Pagas la cuota mensual hasta el dia 15 de cada mes.</li>
                <li data-reveal><span>3</span> Estoy preparando la edición a partir del 16 de cada mes.</li>
                <li data-reveal><span>4</span> Se envía a tu dirección postal.</li>
                <li data-reveal><span>5</span> Cada mes recibes una edición nueva mientras mantengas la suscripción activa.</li>
            </ol>
            <dl class="mailclub-facts">
                <div><dt>Fecha de corte</dt><dd>{{ $settings->cutoff_info ?: 'Día '.$settings->cutoffDay().' de cada mes, a las 00:00 (hora de Madrid)' }}</dd></div>
                <div><dt>Cobro</dt><dd>{{ $settings->billing_info ?: 'Por definir' }}</dd></div>
                <div><dt>Envío</dt><dd>{{ $settings->shipping_info ? \Illuminate\Support\Str::limit($settings->shipping_info, 160) : 'Por definir' }}</dd></div>
            </dl>
            @if ($settings->how_it_works)
                <p class="mailclub-prose">{!! nl2br(e($settings->how_it_works)) !!}</p>
            @endif
            @if ($settings->cancellation_info)
                <p class="mailclub-prose"><strong>Cancelación:</strong> {{ $settings->cancellation_info }}</p>
            @endif
        </section>

        @if ($faqs->isNotEmpty())
            <section class="mailclub-section" aria-labelledby="mailclub-faq">
                <h2 id="mailclub-faq">Preguntas frecuentes</h2>
                <div class="mailclub-faq">
                    @foreach ($faqs as $faq)
                        <details>
                            <summary>{{ $faq->question }}</summary>
                            <p>{!! nl2br(e($faq->answer)) !!}</p>
                        </details>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="mailclub-section mailclub-section--cta" aria-labelledby="mailclub-final">
            <h2 id="mailclub-final">Recibe la próxima carta</h2>
            @include('public.mail-club.partials.cta', ['variant' => 'final'])
            <p><a class="text-link" href="{{ route('mailclub.archive') }}">Ver ediciones anteriores</a></p>
            @if ($pastEditions->isNotEmpty())
                <ul class="mailclub-recent">
                    @foreach ($pastEditions as $past)
                        <li><a href="{{ route('mailclub.edition', $past->slug) }}">{{ $past->periodLabel() }} · {{ $past->title }}</a></li>
                    @endforeach
                </ul>
            @endif
        </section>
    </article>
</x-app>
