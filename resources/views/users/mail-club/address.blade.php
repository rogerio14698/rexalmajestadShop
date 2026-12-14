<x-app title="Dirección del Mail Club | Rexalmajestad">
    <section class="account-page" aria-labelledby="mc-address-title">
        <header>
            <h1 id="mc-address-title">Dirección de envío</h1>
            <p>Aquí recibirás las ediciones del Mail Club. Es independiente de tus datos de facturación.</p>
        </header>

        <x-account-navigation :breadcrumbs="['Mail Club' => route('account.mailclub'), 'Dirección' => '']" />

        @if (session('status'))
            <p class="account-status" role="status">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('account.mailclub.address.update') }}" class="account-privacy-box">
            @csrf
            @method('PUT')
            <x-form-field name="recipient" label="Nombre y apellidos del destinatario" required :value="$address?->recipient" autocomplete="name" />
            <x-form-field name="line_1" label="Dirección y número" required :value="$address?->line_1" autocomplete="address-line1" />
            <x-form-field name="line_2" label="Piso, puerta o complemento" :value="$address?->line_2" autocomplete="address-line2" />
            <x-form-field name="postal_code" label="Código postal" required :value="$address?->postal_code" autocomplete="postal-code" />
            <x-form-field name="city" label="Ciudad" required :value="$address?->city" autocomplete="address-level2" />
            <x-form-field name="region_code" label="Provincia o región" required :value="$address?->region_code" autocomplete="address-level1" />
            <x-form-field name="country_code" label="País (código ISO de 2 letras, p. ej. ES)" required :value="$address?->country_code ?? 'ES'" autocomplete="country" />
            <x-form-field name="phone" label="Teléfono de contacto para el transportista (opcional)" type="tel" :value="$address?->phone" autocomplete="tel" />
            <x-button type="submit">Guardar dirección</x-button>
        </form>
    </section>
</x-app>
