{{-- Pie de página. Orden y visibilidad: admin > Contenido > Enlaces del pie. --}}
@php
    $socialLinks = \App\Models\SocialLink::query()->active()->get();
    $legalDocuments = \App\Models\LegalDocument::query()->published()->orderBy('id')->get()->keyBy(fn ($document) => 'footer:legal:'.$document->id);
    $rows = \Illuminate\Support\Facades\Schema::hasColumn('navigation_links', 'placement')
        ? \App\Models\NavigationLink::query()->inFooter()->get()->keyBy('key')
        : collect();

    // Un enlace fijo o legal sin fila se muestra por defecto y al final.
    $entries = $rows->filter(fn ($link) => ! $link->isLegalDocument() || $legalDocuments->has($link->key));
    foreach (array_merge(\App\Models\NavigationLink::FOOTER_BUILT_IN, $legalDocuments->keys()->all()) as $missing) {
        if (! $entries->has($missing)) {
            $entries->put($missing, new \App\Models\NavigationLink(['key' => $missing, 'sort_order' => 999, 'is_active' => true]));
        }
    }
    $entries = $entries->where('is_active', true)->sortBy([['sort_order', 'asc'], ['id', 'asc']]);
@endphp
<footer class="site-footer">
    @php
        $seo = \App\Models\SeoSetting::resolved();
    @endphp
    @if ($seo['logo_url'])
        @php
            // URL relativa al host actual: evita contenido mixto/host erróneo si APP_URL no coincide con el dominio.
            $footerLogo = parse_url($seo['logo_url'], PHP_URL_PATH) ?: $seo['logo_url'];
        @endphp
        <a class="site-footer__brand" href="{{ route('home') }}">
            <img src="{{ $footerLogo }}" alt="{{ $seo['profile_name'] ?? 'Rexalmajestad' }}" width="120" height="40" decoding="async">
        </a>
    @endif
    <nav aria-label="Navegación del pie">
        @foreach ($entries as $entry)
            @php
                $key = $entry->key;
            @endphp
            @if ($key === 'footer:shop')
                <a href="{{ route('shop.index') }}">{{ $entry->label ?: 'Tienda' }}</a>
            @endif
            @if ($key === 'footer:bio')
                <a href="{{ route('portfolio') }}">{{ $entry->label ?: 'Bio' }}</a>
            @endif
            @if ($key === 'footer:exhibitions')
                <a href="{{ route('exhibitions.index') }}">{{ $entry->label ?: 'Exposiciones' }}</a>
            @endif
            @if ($key === 'footer:contact')
                <a href="{{ route('contact.create') }}">{{ $entry->label ?: 'Contacto' }}</a>
            @endif
            @if ($entry->isLegalDocument())
                @php
                    $document = $legalDocuments->get($key);
                @endphp
                <a href="{{ route('legal.page', ['slug' => $document->slug]) }}">{{ $document->title }}</a>
            @endif
            @if (! $entry->isManaged())
                <a href="{{ $entry->resolvedUrl() }}">{{ $entry->label }}</a>
            @endif
        @endforeach
        @if ($legalDocuments->isEmpty())
            <a href="{{ route('legal.page', ['slug' => 'aviso-legal']) }}">Aviso Legal</a>
            <a href="{{ route('legal.page', ['slug' => 'privacidad']) }}">Política de Privacidad</a>
            <a href="{{ route('legal.page', ['slug' => 'cookies']) }}">Cookies</a>
        @endif
    </nav>
    <div class="enlacesRedes">
        @if ($socialLinks->isNotEmpty())
            <ul>
                @foreach ($socialLinks as $link)
                    <li>
                        <a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer">
                            <span>{{ $link->name }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        <p>&copy; {{ date('Y') }} {{ config('app.name', 'Rexalmajestad') }} Todos los derechos reservados.</p>
    </div>
</footer>
