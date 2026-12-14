{{-- Navegación principal. El orden y la visibilidad se gestionan en admin: Contenido > Enlaces de la web. Las categorías se editan en /admin/categories. --}}
@php
    $schema = \Illuminate\Support\Facades\Schema::class;
    $parentCategories = $schema::hasTable('categories')
        ? \App\Models\Category::query()->whereNull('parent_id')->with('children')->orderBy('position')->orderBy('name')->get()->keyBy(fn ($category) => 'category:'.$category->id)
        : collect();
    $bioSections = $schema::hasTable('portfolio_sections')
        ? \App\Models\PortfolioSection::query()->published()->orderBy('position')->get()
        : collect();
    $allLinks = $schema::hasTable('navigation_links')
        ? \App\Models\NavigationLink::query()->inMenu()->get()->keyBy('key')
        : collect();

    // Un elemento sin fila en la tabla se muestra por defecto y al final.
    $entries = $allLinks->filter(fn ($link) => ! $link->isCategory() || $parentCategories->has($link->key));
    foreach (array_merge(\App\Models\NavigationLink::BUILT_IN, $parentCategories->keys()->all()) as $missing) {
        if (! $entries->has($missing)) {
            $entries->put($missing, new \App\Models\NavigationLink(['key' => $missing, 'sort_order' => 999, 'is_active' => true]));
        }
    }
    $entries = $entries->where('is_active', true)->sortBy([['sort_order', 'asc'], ['id', 'asc']]);
    $sortOf = fn (string $key): int => (int) ($allLinks->get($key)?->sort_order ?? 999);
@endphp
<nav class="site-menu__nav" aria-label="Navegación principal">
    <ul class="site-menu__accordion">
        @foreach ($entries as $entry)
            @php
                $key = $entry->key;
            @endphp

            @if ($entry->isCategory())
                @php
                    $parentCat = $parentCategories->get($key);
                    $visibleChildren = $parentCat->children
                        ->filter(fn ($child) => (bool) ($allLinks->get('category:'.$child->id)?->is_active ?? true))
                        ->sortBy(fn ($child) => $sortOf('category:'.$child->id));
                @endphp
                @if ($visibleChildren->isNotEmpty())
                    <li class="site-menu__item site-menu__item--has-children">
                        <details class="site-menu__details" @if (request()->is('obras/'.$parentCat->slug.'*')) open @endif>
                            <summary class="site-menu__summary">
                                <span>{{ $parentCat->name }}</span>
                                <span class="site-menu__indicator" aria-hidden="true">+</span>
                            </summary>
                            <ul class="site-menu__sublist">
                                <li>
                                    <a href="{{ route('artworks.category', ['category' => $parentCat->slug]) }}"
                                        class="site-menu__sublink {{ request()->is('obras/'.$parentCat->slug) ? 'is-active' : '' }}">
                                        Ver todo {{ $parentCat->name }}
                                    </a>
                                </li>
                                @foreach ($visibleChildren as $childCat)
                                    <li>
                                        <a href="{{ route('artworks.category', ['category' => $childCat->slug]) }}"
                                            class="site-menu__sublink {{ request()->is('obras/'.$childCat->slug) ? 'is-active' : '' }}">
                                            {{ $childCat->name }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    </li>
                @else
                    <li class="site-menu__item">
                        <a href="{{ route('artworks.category', ['category' => $parentCat->slug]) }}"
                            class="site-menu__link {{ request()->is('obras/'.$parentCat->slug) ? 'is-active' : '' }}">
                            {{ $parentCat->name }}
                        </a>
                    </li>
                @endif
            @endif
            @if ($key === 'bio')
                {{-- Sección Bio con desglose dinámico en acordeón --}}
                <li class="site-menu__item site-menu__item--has-children">
                    <details class="site-menu__details" @if (request()->routeIs('portfolio')) open @endif>
                        <summary class="site-menu__summary">
                            <span>{{ $entry->label ?: 'Bio' }}</span>
                            <span class="site-menu__indicator" aria-hidden="true">+</span>
                        </summary>
                        <ul class="site-menu__sublist">
                            <li>
                                <a href="{{ route('portfolio') }}" class="site-menu__sublink">
                                    Biografía & Statement
                                </a>
                            </li>
                            @forelse ($bioSections as $bSec)
                                <li>
                                    <a href="{{ route('portfolio') }}#sec-{{ $bSec->id }}" class="site-menu__sublink">
                                        {{ $bSec->heading }}
                                    </a>
                                </li>
                            @empty
                                <li>
                                    <a href="{{ route('portfolio') }}" class="site-menu__sublink">
                                        Currículum & Trayectoria
                                    </a>
                                </li>
                            @endforelse
                        </ul>
                    </details>
                </li>
            @endif
            @if ($key === 'contact')
                <li class="site-menu__item">
                    <a href="{{ route('contact.create') }}" class="site-menu__link {{ request()->routeIs('contact.create') ? 'is-active' : '' }}">
                        {{ $entry->label ?: 'Contacto' }}
                    </a>
                </li>
            @endif
            @if ($key === 'shop')
                <li class="site-menu__item">
                    <a href="{{ route('shop.index') }}" class="site-menu__link {{ request()->routeIs('shop.index') ? 'is-active' : '' }}">
                        {{ $entry->label ?: 'Tienda' }}
                    </a>
                </li>
            @endif
            @if ($key === 'account')
                <li class="site-menu__item">
                    <a href="{{ auth()->check() ? route('account.dashboard') : route('login') }}" class="site-menu__link">
                        {{ auth()->check() ? 'Mi cuenta' : 'Login' }}
                    </a>
                </li>
            @endif
            @if ($key === 'cart')
                <li class="site-menu__item site-menu__item--cart">
                    <a href="{{ route('cart.show') }}" class="site-menu__link">
                        {{ $entry->label ?: 'Carrito' }}
                    </a>
                </li>
            @endif
            @if ($key === 'logout')
                @auth
                    <li class="site-menu__item">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="site-menu__logout-btn" type="submit">{{ $entry->label ?: 'Cerrar sesión' }}</button>
                        </form>
                    </li>
                @endauth
            @endif
            @if (! $entry->isManaged())
                <li class="site-menu__item">
                    <a href="{{ $entry->resolvedUrl() }}" class="site-menu__link {{ request()->is(ltrim($entry->url, '/').'*') ? 'is-active' : '' }}">
                        {{ $entry->label }}
                    </a>
                </li>
            @endif
        @endforeach
    </ul>
</nav>
