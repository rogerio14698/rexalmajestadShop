@php
    $gallery = $edition->galleryUrls();
@endphp
<x-app :title="$edition->title.' · '.$edition->periodLabel().' | '.$settings->name" :description="\Illuminate\Support\Str::limit(strip_tags((string) ($edition->summary ?: $edition->description)), 155)" :canonical="route('mailclub.edition', $edition->slug)">
    <article class="mailclub">
        <header class="mailclub-subhero">
            <p class="mailclub-ticket__period">{{ $edition->periodLabel() }} · {{ $edition->status->label() }}</p>
            <h1>{{ $edition->title }}</h1>
            @if ($edition->summary)
                <p>{{ $edition->summary }}</p>
            @endif
            <p><a class="text-link" href="{{ route('mailclub.archive') }}">← Todas las ediciones</a></p>
        </header>

        @if ($edition->status->value === 'unavailable')
            <p class="mailclub__notice" role="status">Esta edición ya no está disponible.</p>
        @endif

        @if ($edition->coverUrl())
            <figure class="mailclub-plate">
                <img src="{{ $edition->coverUrl() }}" alt="Portada de {{ $edition->title }}" loading="eager" decoding="async">
            </figure>
        @endif

        <section class="mailclub-section">
            @if ($edition->description)
                <p class="mailclub-prose">{!! nl2br(e($edition->description)) !!}</p>
            @endif
            @if (! empty($edition->contents))
                <h2>Contenido incluido</h2>
                <ul class="mailclub-list">
                    @foreach ($edition->contents as $content)
                        <li>
                            <strong>{{ $content['title'] ?? '' }}</strong>
                            @if (! empty($content['description']))
                                — {{ $content['description'] }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($edition->safeVideoUrl())
                <p><a class="button button--quiet" href="{{ $edition->safeVideoUrl() }}" rel="noopener noreferrer" target="_blank">Ver el vídeo</a></p>
            @endif
            @if ($edition->extra_info)
                <p class="mailclub-prose">{!! nl2br(e($edition->extra_info)) !!}</p>
            @endif
            <p class="mailclub-ticket__ship">Envío: {{ $edition->shipping_estimate ?: 'fecha por definir' }}</p>
            @if ($edition->status->value !== 'unavailable')
                @include('public.mail-club.partials.cta', ['variant' => 'inline'])
            @endif
        </section>

        @if (count($gallery) > 0)
            <section class="mailclub-section" aria-label="Galería">
                <ul class="mailclub-gallery">
                    @foreach ($gallery as $image)
                        <li><img src="{{ $image }}" alt="Imagen de {{ $edition->title }}" loading="lazy" decoding="async"></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
</x-app>
