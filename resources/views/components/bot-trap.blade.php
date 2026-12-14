{{-- Trampa anti-bot: señuelo oculto (clase .checkout-form__honeypot) y token con la hora de carga. Ver App\Support\FormTrap. --}}
<div class="checkout-form__honeypot" aria-hidden="true">
    <label>Sitio web <input type="text" name="{{ \App\Support\FormTrap::HONEYPOT_FIELD }}" value="" tabindex="-1" autocomplete="off"></label>
</div>
<input type="hidden" name="{{ \App\Support\FormTrap::TOKEN_FIELD }}" value="{{ \App\Support\FormTrap::issue() }}">
