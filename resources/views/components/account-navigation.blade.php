@props(['breadcrumbs' => []])

@php
    $currentRoute = request()->route()?->getName();
@endphp

@if (!empty($breadcrumbs))
    <nav class="account-breadcrumbs" aria-label="Miga de pan">
        <ol>
            <li><a href="{{ route('home') }}">Inicio</a></li>
            <li><a href="{{ route('account.dashboard') }}">Mi cuenta</a></li>
            @foreach ($breadcrumbs as $label => $url)
                @if ($loop->last && (is_numeric($label) || empty($url)))
                    <li aria-current="page"><span>{{ is_numeric($label) ? $url : $label }}</span></li>
                @else
                    <li><a href="{{ $url }}">{{ $label }}</a></li>
                @endif
            @endforeach
        </ol>
    </nav>
@endif

<nav class="account-public-nav" aria-label="Navegación al sitio público">
    <span class="account-public-nav__label">Explorar sitio:</span>
    @foreach (\App\Models\AccountNavigationLink::menu('explore') as $link)
        <a href="{{ $link->resolvedUrl() }}" @if ($link->isCurrent()) aria-current="page" @endif>{{ $link->label }}</a>
    @endforeach
</nav>

<nav class="account-nav" aria-label="Secciones de cuenta">
    @foreach (\App\Models\AccountNavigationLink::menu('account') as $link)
        <a href="{{ $link->resolvedUrl() }}" @if ($link->isCurrent()) aria-current="page" @endif>{{ $link->label }}</a>
    @endforeach
</nav>
