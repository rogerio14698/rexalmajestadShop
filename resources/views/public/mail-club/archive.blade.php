<x-app :title="'Ediciones anteriores | '.$settings->name" description="Archivo de ediciones del Mail Club." :canonical="route('mailclub.archive')">
    <article class="mailclub">
        <header class="mailclub-subhero">
            <h1>Ediciones del {{ $settings->name }}</h1>
            <p>Cada mes una edición nueva. Las anteriores se conservan aquí para consultarlas.</p>
            <p><a class="text-link" href="{{ route('mailclub.index') }}">← Volver al Mail Club</a></p>
        </header>

        @php
            $groups = [
                ['title' => 'Edición actual', 'editions' => collect([$current])->filter(), 'badge' => 'Actual'],
                ['title' => 'Ediciones anteriores', 'editions' => $past, 'badge' => 'Anterior'],
                ['title' => 'Archivadas', 'editions' => $archived, 'badge' => 'Archivada'],
                ['title' => 'Ya no disponibles', 'editions' => $unavailable, 'badge' => 'No disponible'],
            ];
        @endphp

        @foreach ($groups as $group)
            @if ($group['editions']->isNotEmpty())
                <section class="mailclub-section" aria-labelledby="group-{{ \Illuminate\Support\Str::slug($group['title']) }}">
                    <h2 id="group-{{ \Illuminate\Support\Str::slug($group['title']) }}">{{ $group['title'] }}</h2>
                    <ul class="mailclub-folders">
                        @foreach ($group['editions'] as $edition)
                            <li class="mailclub-folder" data-reveal>
                                <a href="{{ route('mailclub.edition', $edition->slug) }}">
                                    @if ($edition->coverUrl())
                                        <img src="{{ $edition->coverUrl() }}" alt="" loading="lazy" decoding="async">
                                    @endif
                                    <span class="mailclub-folder__tab">{{ $group['badge'] }}</span>
                                    <span class="mailclub-folder__period">{{ $edition->periodLabel() }}</span>
                                    <span class="mailclub-folder__title">{{ $edition->title }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach

        @if (! $current && $past->isEmpty() && $archived->isEmpty() && $unavailable->isEmpty())
            <p class="mailclub-empty">Todavía no hay ediciones publicadas.</p>
        @endif
    </article>
</x-app>
